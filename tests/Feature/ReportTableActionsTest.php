<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\InboundData;
use App\Filament\Pages\InboundWork;
use App\Filament\Pages\LaporanAgingStock;
use App\Filament\Pages\LaporanInbound;
use App\Filament\Pages\LaporanMovementLog;
use App\Filament\Pages\LaporanOkupansi;
use App\Filament\Pages\LaporanOutbound;
use App\Filament\Pages\LaporanPiutang;
use App\Filament\Pages\LaporanStockByLocation;
use App\Filament\Pages\OutboundWork;
use App\Filament\Pages\RincianTagihan;
use App\Filament\Pages\RoomMap;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReportTableActionsTest extends TestCase
{
    use RefreshDatabase;

    public static function reports(): array
    {
        return [
            [LaporanStockByLocation::class, Cage::class, ['riwayatCage', 'lihatLokasi']],
            [LaporanInbound::class, InboundOrder::class, ['tandaTerima', 'bukaOrder']],
            [LaporanOutbound::class, Pick::class, ['suratJalan', 'bukaOrder']],
            [LaporanAgingStock::class, Cage::class, ['riwayatCage', 'lihatLokasi']],
            [LaporanOkupansi::class, Location::class, ['lihatPeta']],
            [LaporanMovementLog::class, StockMovement::class, ['bukaReferensi']],
            [LaporanPiutang::class, Invoice::class, ['bukaInvoice', 'lihatInvoice']],
        ];
    }

    #[DataProvider('reports')]
    public function test_all_reports_have_column_picker_and_icon_actions_without_row_drawers(string $pageClass, string $modelClass, array $names): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $page = Livewire::test($pageClass)->assertSuccessful()->assertTableActionDoesNotExist('recordDetails');
        $table = $page->instance()->getTable();
        $this->assertTrue($table->hasToggleableColumns());
        $this->assertSame('Kolom', $table->getToggleColumnsTriggerAction()->getLabel());
        $this->assertSame('Aksi', $table->getActionsColumnLabel());
        $this->assertNull($table->getRecordAction(new $modelClass));
        $this->assertNull($table->getRecordUrl(new $modelClass));
        $this->assertSame($names, array_map(fn ($action) => $action->getName(), $table->getActions()));
        foreach ($table->getActions() as $action) {
            $this->assertTrue($action->isIconButton());
            $this->assertNotEmpty($action->getTooltip());
            $expectedIcon = match ($action->getName()) {
                'tandaTerima', 'suratJalan', 'lihatInvoice' => 'heroicon-o-printer',
                'riwayatCage' => 'heroicon-o-clock',
                'lihatLokasi' => 'heroicon-o-map-pin',
                'lihatPeta' => 'heroicon-o-map',
                'bukaInvoice' => 'heroicon-o-document-text',
                default => 'heroicon-o-arrow-top-right-on-square',
            };
            $this->assertSame($expectedIcon, $action->getIcon());
            $this->assertStringContainsString('kent-report-action', $action->getExtraAttributes()['class']);
            $this->assertStringNotContainsString('wms-table-action--view', $action->getExtraAttributes()['class']);
        }
        foreach ($table->getColumns() as $column) {
            $this->assertTrue($column->isToggleable());
            $this->assertFalse($column->isToggledHiddenByDefault());
            $this->assertFalse($column->isToggledHidden());
            $this->assertNull($column->getAction());
        }
        [$amounts, $description] = match ($pageClass) {
            LaporanStockByLocation::class => [['jumlah_dus_sisa', 'net_kg', 'reserved_kg'], 'product.deskripsi'],
            LaporanAgingStock::class => [['jumlah_dus_sisa', 'net_kg', 'aging_hari'], 'product.deskripsi'],
            LaporanInbound::class => [['total_berat', 'total_dus', 'plugin_jam'], 'cages.product.deskripsi'],
            LaporanOutbound::class => [['dus_aktual', 'net_kg_keluar', 'cage.net_kg'], 'outboundLine.product.deskripsi'],
            LaporanOkupansi::class => [['kapasitas', 'occupying_cages_count', 'okupansi_persen'], 'kode'],
            LaporanMovementLog::class => [['dus', 'net_kg'], 'cage.product.deskripsi'],
            LaporanPiutang::class => [['total', 'subtotal', 'diskon', 'ppn', 'umur_hari'], 'customer.nama'],
        };
        foreach ($amounts as $name) {
            $expectedAlignment = $pageClass !== LaporanOkupansi::class && ! $table->getColumn($name)->isBadge() && in_array($name, ['plugin_jam', 'kapasitas', 'occupying_cages_count', 'total', 'subtotal', 'diskon', 'ppn'], true) ? 'end' : 'center';
            $this->assertSame($expectedAlignment, $table->getColumn($name)->getAlignment(), $name);
        }
        $this->assertSame($pageClass === LaporanOkupansi::class ? 'center' : 'start', $table->getColumn($description)->getAlignment());
        foreach ($table->getColumns() as $column) {
            $name = $column->getName();
            if ($pageClass === LaporanOkupansi::class || $name === 'outboundOrder.no_kendaraan') {
                $this->assertSame('center', $column->getAlignment(), $name);
            }
            if ($column instanceof TextColumn && $column->isDate()) {
                $this->assertSame('center', $column->getAlignment(), $name);
                $this->assertSame('20 Nov 2026', $column->formatState('2026-11-20 09:30:00'), $name);
            }
            if (in_array($name, ['cage_id', 'cage.cage_id', 'product.kode', 'outboundLine.product.kode', 'cages.product.kode', 'cages.cageAsset.kode', 'product.uom', 'lot_no', 'inboundOrder.no', 'inboundOrder.asn_no', 'stack_position', 'cage.id'], true)) {
                $this->assertSame('center', $column->getAlignment(), $name);
            }
            if ($name === 'outboundOrder.status') {
                $this->assertSame('gray', $column->getColor('draft'));
                $this->assertSame('warning', $column->getColor('proses'));
                $this->assertSame('success', $column->getColor('selesai'));
            }
            if ($pageClass === LaporanPiutang::class && $name === 'status') {
                $this->assertSame('warning', $column->getColor('terbit'));
            }
            if (in_array($name, ['stock_status', 'cage.stock_status'], true)) {
                foreach (['Normal' => 'success', 'Hold' => 'warning', 'Damaged' => 'danger'] as $state => $color) {
                    $this->assertSame($color, $column->getColor($state));
                }
            }
            if (in_array($name, ['status', 'cage.status'], true) && in_array($pageClass, [LaporanStockByLocation::class, LaporanAgingStock::class, LaporanOutbound::class], true)) {
                foreach ([CageStatus::STORED, CageStatus::PARTIAL, CageStatus::OUT] as $state) {
                    $this->assertSame(match ($state) {
                        CageStatus::STORED => 'success', CageStatus::PARTIAL => 'warning', default => 'danger'
                    }, $column->getColor($state));
                }
            }
        }

        // Existing filtered exports remain header actions, not row actions.
        $page->assertTableActionExists('export')->assertTableActionExists('exportPdf');
    }

    public function test_old_compact_preferences_are_reset_once_and_later_column_choices_persist(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $cage = $this->cage();
        $key = 'tables.'.md5(LaporanStockByLocation::class).'_toggled_columns';
        session()->put($key, ['product' => ['deskripsi' => false], 'tare_kg' => false]);
        $unrelated = 'tables.'.md5(InboundData::class).'_toggled_columns';
        session()->put($unrelated, ['lot_no' => false]);
        $page = Livewire::test(LaporanStockByLocation::class)
            ->assertSet('toggledTableColumns.product.deskripsi', true)
            ->assertSet('toggledTableColumns.tare_kg', true)
            ->assertSee('Produk laporan');
        $page->set('toggledTableColumns.product.deskripsi', false)->set('toggledTableColumns.tare_kg', false);
        Livewire::test(LaporanStockByLocation::class)
            ->assertSet('toggledTableColumns.product.deskripsi', false)
            ->assertSet('toggledTableColumns.tare_kg', false);
        $this->assertSame(['lot_no' => false], session()->get($unrelated));
    }

    public function test_inbound_lists_all_products_and_descriptions_without_duplicating_order_totals(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $cage = $this->cage();
        $product = Product::create(['customer_id' => $cage->customer_id, 'kode' => 'SKU-KEDUA', 'deskripsi' => 'Produk kedua', 'uom' => 'dus']);
        $asset = CageAsset::create(['kode' => 'D-KEDUA', 'barcode' => 'D-KEDUA', 'pallet_type_id' => $cage->pallet_type_id]);
        $second = $cage->replicate();
        $second->cage_asset_id = $asset->id;
        $second->product_id = $product->id;
        $second->stack_position = 2;
        $second->save();
        $page = Livewire::test(LaporanInbound::class)
            ->assertCountTableRecords(1)->assertSee('Produk laporan')->assertSee('Produk kedua')
            ->assertSee('SKU-REPORT')->assertSee('SKU-KEDUA')->assertSee('D-REPORT')->assertSee('D-KEDUA');
        $row = $page->instance()->getFilteredTableQuery()->first();
        $this->assertSame(2, (int) $row->cages_count);
        $this->assertEquals(20, $row->total_dus);
        $this->assertEquals(200, $row->total_berat);
    }

    public function test_field_roles_cannot_access_any_report_or_its_actions(): void
    {
        foreach (['forkliftDriver', 'gateSecurity'] as $role) {
            $this->actingAs(User::factory()->{$role}()->create());
            foreach (self::reports() as [$class]) {
                $this->get($class::getUrl())->assertForbidden();
            }
        }
    }

    private function cage(): Cage
    {
        $customer = Customer::create(['kode' => 'REPORT', 'nama' => 'Pelanggan Laporan']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU-REPORT', 'deskripsi' => 'Produk laporan', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet Laporan', 'tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'D-REPORT', 'barcode' => 'D-REPORT', 'pallet_type_id' => $pallet->id]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today(), 'supplier' => 'Supplier lengkap']);
        $location = Location::create(['kode' => '2-01-02', 'chamber' => '2', 'baris' => '01', 'kolom' => 2, 'kapasitas' => 10]);

        return Cage::create([
            'cage_asset_id' => $asset->id, 'inbound_id' => $order->id, 'customer_id' => $customer->id,
            'product_id' => $product->id, 'pallet_type_id' => $pallet->id, 'location_id' => $location->id,
            'status' => 'STORED', 'stock_status' => 'Normal', 'tgl_masuk' => now(), 'stack_position' => 1,
            'lot_no' => 'LOT-REPORT', 'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10,
            'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100, 'tare_alasan' => 'Koreksi terverifikasi',
        ]);
    }

    public function test_cage_details_can_be_revealed_and_history_and_map_links_keep_the_correct_cycle(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $cage = $this->cage();
        foreach ([LaporanStockByLocation::class, LaporanAgingStock::class] as $class) {
            $page = Livewire::test($class)->assertCanSeeTableRecords([$cage]);
            foreach (['id', 'status', 'stock_status', 'customer.nama', 'product.kode', 'product.deskripsi', 'lot_no', 'nomor_code', 'pricingType.nama', 'jumlah_dus_awal', 'jumlah_dus_sisa', 'net_kg', 'gross_kg', 'tare_kg', 'tare_alasan', 'palletType.nama', 'inboundOrder.no', 'tgl_masuk', 'stack_position', 'tgl_keluar', 'expiry_date'] as $column) {
                $page->assertTableColumnExists($column);
            }
            $page->assertSet('toggledTableColumns.tare_alasan', true)
                ->assertTableColumnVisible('tare_alasan')->assertSee('Koreksi terverifikasi')
                ->assertTableActionHasUrl('riwayatCage', LaporanMovementLog::getUrl(['cage' => $cage->id]), $cage)
                ->assertTableActionHasUrl('lihatLokasi', RoomMap::getUrl(['location' => $cage->location_id, 'cage' => $cage->id]), $cage);
        }
        Livewire::test(LaporanOkupansi::class)
            ->assertTableActionHasUrl('lihatPeta', RoomMap::getUrl(['location' => $cage->location_id]), $cage->location);
        $this->get(RoomMap::getUrl(['location' => $cage->location_id, 'cage' => $cage->id]))
            ->assertSuccessful()->assertSee('data-initial-location="'.$cage->location_id.'"', false)
            ->assertSee('data-initial-cage="'.$cage->id.'"', false);
        $cage->update(['location_id' => null]);
        Livewire::test(LaporanAgingStock::class)->assertTableActionDisabled('lihatLokasi', $cage);
    }

    public function test_inbound_documents_are_disabled_without_cages_and_optional_columns_persist(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $cage = $this->cage();
        $empty = InboundOrder::create(['customer_id' => $cage->customer_id, 'tanggal' => today()]);
        $page = Livewire::test(LaporanInbound::class)
            ->assertTableActionDisabled('tandaTerima', $empty)
            ->assertTableActionEnabled('tandaTerima', $cage->inbound_id)
            ->assertTableActionHasUrl('tandaTerima', route('inbound-orders.receipt', $cage->inboundOrder), $cage->inbound_id)
            ->assertTableActionHasUrl('bukaOrder', InboundWork::getUrl(['order' => $cage->inbound_id]), $cage->inboundOrder)
            ->assertSet('toggledTableColumns.supplier', true)
            ->assertTableColumnVisible('supplier')->assertSee('Supplier lengkap');
        $page->set('toggledTableColumns.supplier', false);
        Livewire::test(LaporanInbound::class)->assertSet('toggledTableColumns.supplier', false);
        $page->searchTable($empty->no)->assertCanSeeTableRecords([$empty])->assertCanNotSeeTableRecords([$cage->inboundOrder]);
    }

    public function test_outbound_and_movement_icons_open_their_actual_source_and_disable_missing_references(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $cage = $this->cage();
        $order = OutboundOrder::create(['customer_id' => $cage->customer_id, 'tanggal' => today(), 'dock_finalization' => true]);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $cage->product_id, 'qty_diminta' => 10, 'uom' => 'dus']);
        $pick = Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 10, 'dus_aktual' => 10, 'net_kg_keluar' => 70, 'picked_at' => now()]);
        Livewire::test(LaporanOutbound::class)->assertCanNotSeeTableRecords([$pick]);
        $pick->update(['gateout_at' => now()]);
        Livewire::test(LaporanOutbound::class)->assertTableActionEnabled('suratJalan', $pick)
            ->assertSet('toggledTableColumns.outboundLine.product.deskripsi', false)
            ->set('toggledTableColumns.outboundLine.product.deskripsi', true)
            ->assertSee('Produk laporan')
            ->assertTableColumnStateSet('outboundLine.product.deskripsi', 'Produk laporan', $pick)
            ->assertTableColumnStateSet('net_kg_keluar', 70, $pick)
            ->assertTableColumnStateSet('cage.net_kg', 100, $pick)
            ->assertTableActionHasUrl('bukaOrder', OutboundWork::getUrl(['order' => $order->id]), $pick);
        $pick->update(['gateout_at' => now()]);
        Livewire::test(LaporanOutbound::class)->assertTableActionEnabled('suratJalan', $pick)
            ->assertTableActionHasUrl('suratJalan', route('outbound-orders.delivery-note', $order), $pick);
        $in = StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => 10, 'net_kg' => 100, 'tanggal' => today(), 'ref_type' => InboundOrder::class, 'ref_id' => $cage->inbound_id]);
        $out = StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 10, 'net_kg' => 100, 'tanggal' => today(), 'ref_type' => 'pick', 'ref_id' => $pick->id]);
        $missing = StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => 0, 'net_kg' => 0, 'tanggal' => today(), 'ref_type' => InboundOrder::class, 'ref_id' => 999999]);
        $unknown = StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 0, 'net_kg' => 0, 'tanggal' => today(), 'ref_type' => 'legacy', 'ref_id' => $pick->id]);
        Livewire::test(LaporanMovementLog::class)->assertSee('Produk laporan')
            ->assertTableActionHasUrl('bukaReferensi', InboundWork::getUrl(['order' => $cage->inbound_id]), $in)
            ->assertTableActionHasUrl('bukaReferensi', OutboundWork::getUrl(['order' => $order->id]), $out)
            ->assertTableActionDisabled('bukaReferensi', $missing)->assertTableActionDisabled('bukaReferensi', $unknown);
    }

    public function test_invoice_breakdown_is_available_in_columns_and_actions_open_charges_and_print(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $customer = Customer::create(['kode' => 'INVOICE', 'nama' => 'Pelanggan Piutang']);
        $invoice = Invoice::create(['customer_id' => $customer->id, 'status' => 'terbit', 'metode' => 'per_palet_periode', 'periode_awal' => today()->startOfMonth(), 'periode_akhir' => today(), 'subtotal' => 120000, 'diskon' => 10000, 'ppn' => 0, 'total' => 110000]);
        $page = Livewire::test(LaporanPiutang::class)
            ->assertTableActionHasUrl('bukaInvoice', RincianTagihan::getUrl(['invoice' => $invoice->id]), $invoice)
            ->assertTableActionHasUrl('lihatInvoice', route('invoices.print', $invoice), $invoice);
        foreach (['status', 'metode', 'jatuh_tempo', 'subtotal', 'diskon', 'ppn'] as $column) {
            $page->assertSet('toggledTableColumns.'.$column, true)->assertTableColumnVisible($column);
        }
        $page->assertTableColumnStateSet('diskon', '10000.00', $invoice)->assertSee('110.000');
    }
}
