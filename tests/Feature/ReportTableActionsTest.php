<?php

namespace Tests\Feature;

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
        }
        foreach ($table->getColumns() as $column) {
            $this->assertTrue($column->isToggleable());
            $this->assertNull($column->getAction());
        }
        // Existing filtered exports remain header actions, not row actions.
        $page->assertTableActionExists('export')->assertTableActionExists('exportPdf');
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
            $page->assertSet('toggledTableColumns.tare_alasan', false)->set('toggledTableColumns.tare_alasan', true)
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
            ->assertSet('toggledTableColumns.supplier', false)->set('toggledTableColumns.supplier', true)
            ->assertTableColumnVisible('supplier')->assertSee('Supplier lengkap');
        Livewire::test(LaporanInbound::class)->assertSet('toggledTableColumns.supplier', true);
        $page->searchTable($empty->no)->assertCanSeeTableRecords([$empty])->assertCanNotSeeTableRecords([$cage->inboundOrder]);
    }

    public function test_outbound_and_movement_icons_open_their_actual_source_and_disable_missing_references(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $cage = $this->cage();
        $order = OutboundOrder::create(['customer_id' => $cage->customer_id, 'tanggal' => today(), 'dock_finalization' => true]);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $cage->product_id, 'qty_diminta' => 10, 'uom' => 'dus']);
        $pick = Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 10, 'dus_aktual' => 10, 'net_kg_keluar' => 100, 'picked_at' => now()]);
        Livewire::test(LaporanOutbound::class)->assertTableActionDisabled('suratJalan', $pick)
            ->assertTableActionHasUrl('bukaOrder', OutboundWork::getUrl(['order' => $order->id]), $pick);
        $pick->update(['gateout_at' => now()]);
        Livewire::test(LaporanOutbound::class)->assertTableActionEnabled('suratJalan', $pick)
            ->assertTableActionHasUrl('suratJalan', route('outbound-orders.delivery-note', $order), $pick);
        $in = StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => 10, 'net_kg' => 100, 'tanggal' => today(), 'ref_type' => InboundOrder::class, 'ref_id' => $cage->inbound_id]);
        $out = StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 10, 'net_kg' => 100, 'tanggal' => today(), 'ref_type' => 'pick', 'ref_id' => $pick->id]);
        $missing = StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => 0, 'net_kg' => 0, 'tanggal' => today(), 'ref_type' => InboundOrder::class, 'ref_id' => 999999]);
        $unknown = StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 0, 'net_kg' => 0, 'tanggal' => today(), 'ref_type' => 'legacy', 'ref_id' => $pick->id]);
        Livewire::test(LaporanMovementLog::class)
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
            $page->assertSet('toggledTableColumns.'.$column, false)->set('toggledTableColumns.'.$column, true)->assertTableColumnVisible($column);
        }
        $page->assertTableColumnStateSet('diskon', '10000.00', $invoice)->assertSee('110.000');
    }
}
