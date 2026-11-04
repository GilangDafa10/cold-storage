<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\InboundData;
use App\Filament\Pages\InboundWork;
use App\Filament\Pages\LaporanMovementLog;
use App\Filament\Pages\OutboundData;
use App\Filament\Pages\OutboundWork;
use App\Filament\Pages\WarehouseStock;
use App\Filament\Resources\CageResource;
use App\Filament\Support\OperationalDataTable;
use App\Filament\Widgets\AttentionWidget;
use App\Models\ActivityLog;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\CageLocationMovement;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\OperationalDataQuery;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class OperationalDataStructureTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Product $product;

    private PalletType $pallet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->actingAs(User::factory()->supervisor()->create());
        $this->customer = Customer::create(['kode' => 'DATA', 'nama' => 'PT Data']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'DATA-SKU', 'deskripsi' => 'Produk Data', 'uom' => 'dus']);
        $this->pallet = PalletType::create(['nama' => 'Palet Data', 'tare_kg' => 20]);
    }

    private function cage(array $values = []): Cage
    {
        $number = CageAsset::count() + 1;
        $asset = CageAsset::create(['kode' => 'DATA-'.$number, 'barcode' => 'DATA-'.$number, 'pallet_type_id' => $this->pallet->id]);
        $order = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => $values['document_date'] ?? today(), 'date_correction_reason' => 'Tanggal sesuai dokumen penerimaan uji']);
        unset($values['document_date']);
        $location = Location::create(['kode' => '1-01-'.$number, 'chamber' => '1', 'baris' => '01', 'kolom' => $number, 'kapasitas' => 12]);

        return Cage::create(array_replace(['customer_id' => $this->customer->id, 'product_id' => $this->product->id, 'inbound_id' => $order->id, 'cage_asset_id' => $asset->id, 'pallet_type_id' => $this->pallet->id, 'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100, 'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'lot_no' => 'LOT-DATA', 'tgl_masuk' => today(), 'status' => CageStatus::STORED, 'stock_status' => 'Normal', 'location_id' => $location->id, 'stack_position' => 1, 'placed_at' => now()], $values));
    }

    public function test_inbound_retains_empty_orders_reused_assets_and_original_inbound_weight(): void
    {
        $empty = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today()]);
        $old = $this->cage(['status' => CageStatus::OUT, 'net_kg' => 0, 'gross_kg' => 0, 'jumlah_dus_sisa' => 0, 'location_id' => null]);
        StockMovement::create(['cage_id' => $old->id, 'tipe' => 'IN', 'net_kg' => 100, 'dus' => 10, 'tanggal' => today(), 'ref_type' => InboundOrder::class, 'ref_id' => $old->inbound_id]);
        $new = $this->cage(['cage_asset_id' => $old->cage_asset_id, 'status' => CageStatus::PENDING, 'location_id' => null, 'stack_position' => null, 'placed_at' => null]);
        $rows = OperationalDataQuery::inbound()->get();
        $this->assertCount(3, $rows);
        $this->assertCount(3, $rows->pluck('id')->unique());
        $this->assertEquals(100, $rows->firstWhere('cage_id', $old->id)->net_kg);
        $this->assertEquals(120, $rows->firstWhere('cage_id', $old->id)->gross_kg);
        $this->assertNull($rows->firstWhere('order_id', $empty->id)->cage_id);
        $this->assertSame($rows->firstWhere('cage_id', $old->id)->cage_code, $rows->firstWhere('cage_id', $new->id)->cage_code);
        Livewire::test(InboundData::class)->assertCanSeeTableRecords($rows)->assertSee($empty->no)->assertSee('Data Inbound')
            ->set('tableGrouping', 'order_no:asc')->assertCanSeeTableRecords($rows);
    }

    public function test_outbound_retains_empty_and_unallocated_lines_and_each_partial_pick(): void
    {
        $empty = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today()]);
        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today(), 'status' => 'proses']);
        $line = $order->lines()->create(['product_id' => $this->product->id, 'qty_diminta' => 50, 'uom' => 'kg']);
        $unallocated = $order->lines()->create(['product_id' => $this->product->id, 'qty_diminta' => 2, 'uom' => 'dus']);
        foreach ([true, false] as $exited) {
            $cage = $this->cage();
            $order->picks()->create(['outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 2, 'dus_aktual' => $exited ? 2 : null, 'net_kg_keluar' => $exited ? 20 : null, 'picked_at' => $exited ? now() : null, 'gateout_at' => $exited ? now() : null]);
        }
        $rows = OperationalDataQuery::outbound()->get();
        $this->assertCount(4, $rows);
        $this->assertCount(4, $rows->pluck('id')->unique());
        $this->assertNull($rows->firstWhere('order_id', $empty->id)->line_id);
        $this->assertSame('Belum dialokasikan', $rows->firstWhere('line_id', $unallocated->id)->task_status);
        $this->assertCount(2, $rows->where('line_id', $line->id));
        Livewire::test(OutboundData::class)->assertCanSeeTableRecords($rows)->filterTable('task_status', 'Sudah keluar')
            ->assertCanSeeTableRecords($rows->where('task_status', 'Sudah keluar'))
            ->assertCanNotSeeTableRecords($rows->where('task_status', '!=', 'Sudah keluar'));
    }

    public function test_warehouse_shows_only_active_cycles_and_distinguishes_kg_and_carton_reservations(): void
    {
        $cartons = $this->cage();
        $loose = $this->cage(['jumlah_dus_awal' => null, 'jumlah_dus_sisa' => null, 'net_kg' => 30]);
        $pending = $this->cage(['status' => CageStatus::PENDING]);
        $out = $this->cage(['status' => CageStatus::OUT]);
        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today(), 'status' => 'proses']);
        $line = $order->lines()->create(['product_id' => $this->product->id, 'qty_diminta' => 50, 'uom' => 'kg']);
        $order->picks()->create(['outbound_line_id' => $line->id, 'cage_id' => $cartons->id, 'dus_rencana' => 3]);
        $order->picks()->create(['outbound_line_id' => $line->id, 'cage_id' => $loose->id, 'dus_rencana' => null, 'net_kg_rencana' => 5.5]);
        $rows = OperationalDataQuery::stock()->get();
        $this->assertCount(2, $rows);
        $this->assertEquals(3, $rows->firstWhere('cage_id', $cartons->id)->reserved_qty);
        $this->assertEquals(7, $rows->firstWhere('cage_id', $cartons->id)->free_qty);
        $this->assertEquals(24.5, $rows->firstWhere('cage_id', $loose->id)->free_qty);
        $this->assertSame('kg', $rows->firstWhere('cage_id', $loose->id)->quantity_unit);
        Livewire::test(WarehouseStock::class)->assertCanSeeTableRecords($rows)->assertSee('Stok Aktif')->assertSee('Peta Kamar')->assertSee('Pindah Lokasi');
        $this->assertSame(4, Cage::count());
        $this->assertDatabaseHas('cages', ['id' => $pending->id]);
        $this->assertDatabaseHas('cages', ['id' => $out->id]);
    }

    public function test_filter_search_and_export_share_same_filtered_rows_and_units(): void
    {
        $cage = $this->cage(['jumlah_dus_awal' => null, 'jumlah_dus_sisa' => null]);
        $other = $this->cage(['lot_no' => 'OTHER-LOT']);
        $row = OperationalDataQuery::inbound()->where('cage_id', $cage->id)->sole();
        $otherRow = OperationalDataQuery::inbound()->where('cage_id', $other->id)->sole();
        $page = Livewire::test(InboundData::class)->searchTable($cage->cage_id)
            ->assertCanSeeTableRecords([$row])->assertCanNotSeeTableRecords([$otherRow])
            ->callAction('exportCsv')->assertFileDownloaded();
        $csv = base64_decode($page->effects['download']['content']);
        $this->assertStringContainsString($cage->cage_id, $csv);
        $this->assertStringNotContainsString($other->cage_id, $csv);
        $this->assertStringContainsString('Net Masuk (kg)', $csv);
    }

    public function test_default_and_filter_sort_use_transaction_dates_instead_of_text_row_ids(): void
    {
        $recent = $this->cage();
        $older = $this->cage(['document_date' => today()->subDay()]);
        $page = Livewire::test(InboundData::class);
        $this->assertSame($recent->id, (int) $page->instance()->getTableRecords()->first()->cage_id);
        $page->filterTable('sort', 'oldest');
        $this->assertSame($older->id, (int) $page->instance()->getTableRecords()->first()->cage_id);
    }

    public function test_inbound_toolbar_combines_status_date_search_and_export_then_resets_every_filter(): void
    {
        $recent = $this->cage(['status' => CageStatus::PENDING]);
        $old = $this->cage(['status' => CageStatus::PENDING, 'document_date' => today()->subDays(10)]);
        $stored = $this->cage();
        $rows = OperationalDataQuery::inbound()->get();
        $recentRow = $rows->firstWhere('cage_id', $recent->id);
        $otherRows = $rows->whereIn('cage_id', [$old->id, $stored->id]);

        $page = Livewire::test(InboundData::class)
            ->filterTable('cage_status', CageStatus::PENDING->value)
            ->filterTable('date', ['from' => today()->format('Y-m-d H:i:s'), 'until' => today()->format('Y-m-d H:i:s')])
            ->assertCanSeeTableRecords([$recentRow])
            ->assertCanNotSeeTableRecords($otherRows)
            ->searchTable($recent->cage_id)
            ->callAction('exportCsv')->assertFileDownloaded();
        $csv = base64_decode($page->effects['download']['content']);
        $this->assertStringContainsString($recent->cage_id, $csv);
        $this->assertStringNotContainsString($old->cage_id, $csv);
        $this->assertStringNotContainsString($stored->cage_id, $csv);

        $page->call('removeTableFilters')
            ->assertSet('tableSearch', '')
            ->assertCanSeeTableRecords($rows)
            ->filterTable('cage_status', CageStatus::PENDING->value)
            ->filterTable('date', ['from' => today()->subDays(10)->toDateString(), 'until' => today()->subDays(10)->toDateString()])
            ->assertCanSeeTableRecords([$rows->firstWhere('cage_id', $old->id)])
            ->assertCanNotSeeTableRecords([$recentRow, $rows->firstWhere('cage_id', $stored->id)]);
    }

    public function test_inbound_order_status_tabs_count_orders_once_filter_export_and_reset(): void
    {
        $pending = $this->cage(['status' => CageStatus::PENDING]);
        $sameOrder = $this->cage();
        $emptyOrder = $sameOrder->inbound_id;
        $sameOrder->update(['inbound_id' => $pending->inbound_id]);
        $completed = $this->cage();
        InboundOrder::whereKey($emptyOrder)->update(['status' => 'draft']);
        InboundOrder::whereKey($pending->inbound_id)->update(['status' => 'proses']);
        InboundOrder::whereKey($completed->inbound_id)->update(['status' => 'selesai']);
        $rows = OperationalDataQuery::inbound()->get();
        $processing = $rows->where('order_status', 'proses');
        $other = $rows->where('order_status', '!=', 'proses');

        $page = Livewire::test(InboundData::class);
        $this->assertSame(['all' => 3, 'draft' => 1, 'proses' => 1, 'selesai' => 1], $page->instance()->orderStatusCounts);
        $page->assertCanSeeTableRecords($rows)->call('gotoPage', 2)
            ->call('selectOrderStatus', 'proses')->assertSet('paginators.page', 1)
            ->assertCanSeeTableRecords($processing)->assertCanNotSeeTableRecords($other)
            ->callAction('exportCsv')->assertFileDownloaded();
        $csv = base64_decode($page->effects['download']['content']);
        $this->assertStringContainsString($pending->cage_id, $csv);
        $this->assertStringContainsString($sameOrder->cage_id, $csv);
        $this->assertStringNotContainsString($completed->cage_id, $csv);

        $page->filterTable('cage_status', CageStatus::STORED->value)
            ->assertCanSeeTableRecords($processing->where('cage_id', $sameOrder->id))
            ->assertCanNotSeeTableRecords($processing->where('cage_id', $pending->id));
        $page->call('removeTableFilters')->assertSet('tableFilters.order_status.value', null)
            ->assertCanSeeTableRecords($rows)
            ->call('selectOrderStatus', 'draft')->assertCanSeeTableRecords($rows->where('order_status', 'draft'))
            ->assertCanNotSeeTableRecords($rows->where('order_status', '!=', 'draft'))
            ->call('selectOrderStatus', 'selesai')->assertCanSeeTableRecords($rows->where('order_status', 'selesai'))
            ->assertCanNotSeeTableRecords($rows->where('order_status', '!=', 'selesai'))
            ->call('selectOrderStatus', 'all')->assertCanSeeTableRecords($rows);
    }

    public function test_outbound_tabs_count_orders_once_and_combine_task_date_search_export_and_reset(): void
    {
        $draft = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today()]);
        $processing = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today(), 'status' => 'proses']);
        $completed = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today()->subDay(), 'status' => 'selesai']);
        $line = $processing->lines()->create(['product_id' => $this->product->id, 'qty_diminta' => 4, 'uom' => 'dus']);
        foreach ([false, true] as $exited) {
            $cage = $this->cage();
            $processing->picks()->create(['outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 2,
                'picked_at' => $exited ? now() : null, 'gateout_at' => $exited ? now() : null]);
        }
        $rows = OperationalDataQuery::outbound()->get();
        $ready = $rows->where('task_status', 'Siap dimuat');
        $page = Livewire::test(OutboundData::class);
        $this->assertSame(['all' => 3, 'draft' => 1, 'proses' => 1, 'selesai' => 1], $page->instance()->orderStatusCounts);
        $page->assertCanSeeTableRecords($rows)->call('gotoPage', 2)
            ->call('selectOrderStatus', 'proses')->assertSet('paginators.page', 1)
            ->assertCanSeeTableRecords($rows->where('order_id', $processing->id))
            ->assertCanNotSeeTableRecords($rows->where('order_id', '!=', $processing->id))
            ->filterTable('task_status', 'Siap dimuat')
            ->filterTable('date', ['from' => today()->format('Y-m-d H:i:s'), 'until' => today()->format('Y-m-d H:i:s')])
            ->searchTable($processing->no)
            ->assertCanSeeTableRecords($ready)->assertCanNotSeeTableRecords($rows->where('task_status', '!=', 'Siap dimuat'))
            ->callAction('exportCsv')->assertFileDownloaded();
        $csv = base64_decode($page->effects['download']['content']);
        $this->assertStringContainsString($ready->sole()->cage_code, $csv);
        $this->assertStringNotContainsString($rows->firstWhere('task_status', 'Sudah keluar')->cage_code, $csv);
        $this->assertStringNotContainsString($draft->no, $csv);
        $this->assertStringContainsString('Satuan Permintaan', $csv);

        $page->call('removeTableFilters')->assertSet('tableSearch', '')
            ->assertSet('tableFilters.order_status.value', null)->assertCanSeeTableRecords($rows)
            ->call('selectOrderStatus', 'draft')->assertCanSeeTableRecords($rows->where('order_id', $draft->id))
            ->assertCanNotSeeTableRecords($rows->where('order_id', '!=', $draft->id))
            ->call('selectOrderStatus', 'selesai')
            ->filterTable('date', ['from' => today()->toDateString(), 'until' => today()->toDateString()])->assertCountTableRecords(0)
            ->filterTable('date', ['from' => today()->subDay()->toDateString(), 'until' => today()->subDay()->toDateString()])
            ->assertCanSeeTableRecords($rows->where('order_id', $completed->id))
            ->call('selectOrderStatus', 'all')->call('removeTableFilters')->assertCanSeeTableRecords($rows);
    }

    public function test_outbound_columns_start_visible_and_keep_user_choices_separate_from_inbound(): void
    {
        $page = Livewire::test(OutboundData::class);
        $columns = $page->get('toggledTableColumns');
        $this->assertCount(count(OperationalDataTable::fields('outbound')), $columns);
        $this->assertNotContains(false, $columns);
        $this->assertSame('Aksi', $page->instance()->getTable()->getColumn('documents')->getLabel());
        $this->assertTrue($page->instance()->getTable()->getColumn('documents')->isClickDisabled());
        $this->assertFalse($page->instance()->getTable()->isFilterable());
        $this->assertTrue($page->instance()->getTable()->areGroupingSettingsHidden());
        $this->assertCount(0, $page->instance()->getTable()->getHeaderActions());
        $page->set('toggledTableColumns.lot_no', false);
        Livewire::test(OutboundData::class)->assertSet('toggledTableColumns.lot_no', false);
        Livewire::test(InboundData::class)->assertSet('toggledTableColumns.lot_no', true);
    }

    public function test_outbound_row_buttons_keep_work_and_delivery_note_destinations_for_admin_and_supervisor(): void
    {
        $draft = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today()]);
        $completed = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today(), 'status' => 'selesai']);
        foreach ([UserRole::ADMIN, UserRole::SUPERVISOR] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            Livewire::test(OutboundData::class)->assertSee('Status tugas')->assertSee('Status order outbound')
                ->assertSee('Lanjut')->assertSee('Koreksi')->assertSee('Surat Jalan')
                ->assertSee(OutboundWork::getUrl(['order' => $draft->id]), false)
                ->assertSee(OutboundWork::getUrl(['order' => $completed->id]), false)
                ->assertSee(route('outbound-orders.delivery-note', $completed->id), false)
                ->assertDontSee('Lanjut / Koreksi')
                ->assertDontSee('Satu baris per SKU/pengambilan.');
        }
        Livewire::test(OutboundData::class)->call('selectOrderStatus', 'invalid')->assertStatus(422);
    }

    public function test_historical_pick_location_does_not_follow_later_moves_of_remaining_stock(): void
    {
        $this->travelTo(now()->startOfSecond());
        $cage = $this->cage();
        $origin = $cage->location;
        ActivityLogger::record('putaway.scan', 'cages', $cage->id, ['location_code' => $origin->kode]);
        $this->travel(1)->minutes();
        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today(), 'status' => 'proses']);
        $line = $order->lines()->create(['product_id' => $this->product->id, 'qty_diminta' => 2, 'uom' => 'dus']);
        $pick = $order->picks()->create(['outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 2, 'dus_aktual' => 2, 'net_kg_keluar' => 20, 'net_kg_sisa' => 80, 'picked_at' => now(), 'gateout_at' => now()]);
        $this->travel(1)->minutes();
        $destination = Location::create(['kode' => '2-01-01', 'chamber' => '2', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 12]);
        CageLocationMovement::create(['cage_id' => $cage->id, 'from_location_id' => $origin->id, 'to_location_id' => $destination->id, 'user_id' => auth()->id(), 'from_position' => 1, 'to_position' => 1, 'reason' => 'Pindahkan sisa barang']);
        $cage->update(['location_id' => $destination->id, 'placed_at' => now(), 'status' => CageStatus::PARTIAL]);
        $this->assertSame($origin->kode, OperationalDataQuery::outbound()->where('pick_id', $pick->id)->sole()->location_code);
        $this->assertSame($destination->kode, OperationalDataQuery::inbound()->where('cage_id', $cage->id)->sole()->location_code);
        Livewire::withQueryParams(['cage' => $cage->id])->test(LaporanMovementLog::class)
            ->assertSee('Riwayat Pindah Lokasi')->assertSee('Pindahkan sisa barang')->assertSee($destination->kode);
        $cage->update(['status' => CageStatus::OUT, 'location_id' => null]);
        $this->assertSame($destination->kode, OperationalDataQuery::inbound()->where('cage_id', $cage->id)->sole()->location_code);
    }

    public function test_order_and_cage_context_cannot_be_mismatched_and_projection_is_read_only(): void
    {
        $cage = $this->cage();
        $other = $this->cage();
        Livewire::withQueryParams(['order' => $other->inbound_id, 'cage' => $cage->id])->test(InboundWork::class)->assertNotFound();
        $row = OperationalDataQuery::inbound()->where('cage_id', $cage->id)->sole();
        $this->expectException(\LogicException::class);
        $row->save();
    }

    public function test_corrections_are_in_work_and_keep_original_stock_with_a_reason(): void
    {
        $cage = $this->cage();
        $before = $cage->only(['net_kg', 'jumlah_dus_sisa', 'location_id', 'tgl_masuk', 'cage_asset_id']);
        Livewire::withQueryParams(['order' => $cage->inbound_id, 'cage' => $cage->id])->test(InboundWork::class)
            ->callAction('correctCage', data: ['lot_no' => 'LOT-FIXED', 'stock_status' => 'Hold', 'expiry_date' => null, 'reason' => 'Koreksi sesuai pemeriksaan barang'])
            ->assertHasNoActionErrors();
        $this->assertSame('LOT-FIXED', $cage->fresh()->lot_no);
        $this->assertEquals($before, $cage->fresh()->only(array_keys($before)));
        $this->assertDatabaseHas('activity_logs', ['aksi' => 'cage.update', 'record_id' => $cage->id]);
        $this->assertSame('Koreksi sesuai pemeriksaan barang', ActivityLog::where('aksi', 'cage.update')->sole()->metadata['reason']);
    }

    public function test_supervisor_can_delete_only_unused_pending_cycle_from_work(): void
    {
        $cage = $this->cage(['status' => CageStatus::PENDING, 'location_id' => null, 'stack_position' => null, 'placed_at' => null]);
        Livewire::withQueryParams(['cage' => $cage->id])->test(InboundWork::class)
            ->callAction('deletePendingCage', data: ['reason' => 'Penerimaan tercatat dua kali'])
            ->assertHasNoActionErrors()->assertSet('correctionCageId', null);
        $this->assertDatabaseMissing('cages', ['id' => $cage->id]);
        $this->assertDatabaseHas('cage_assets', ['id' => $cage->cage_asset_id]);
    }

    public function test_cage_urls_open_warehouse_list_and_no_separate_cage_sidebar_remains(): void
    {
        $cage = $this->cage();
        $this->assertFalse(CageResource::shouldRegisterNavigation());
        $this->get(CageResource::getUrl('index'))->assertOk()->assertSee('Detail Cage');
        $this->followingRedirects()->get(CageResource::getUrl('view', ['record' => $cage]))->assertOk()->assertSee('Detail Cage');
        $groups = collect(filament()->getNavigation())->map(fn ($group) => $group->getLabel());
        $this->assertNotContains('Cage', $groups);
    }

    public function test_floor_roles_and_inactive_accounts_cannot_read_or_export_backoffice_data(): void
    {
        foreach (['forkliftDriver', 'gateSecurity'] as $factory) {
            $this->actingAs(User::factory()->{$factory}()->create());
            foreach ([InboundData::class, OutboundData::class, WarehouseStock::class] as $page) {
                Livewire::test($page)->assertForbidden();
            }
        }
        $this->actingAs(User::factory()->admin()->create(['is_active' => false]));
        Livewire::test(InboundData::class)->assertForbidden();
    }

    public function test_date_ranges_include_boundaries_support_open_ends_and_do_not_export_invalid_ranges(): void
    {
        $this->travelTo(Carbon::parse('2026-11-02 12:00:00'));
        $older = $this->cage(['document_date' => '2026-10-26']);
        $start = $this->cage(['document_date' => '2026-10-27']);
        $end = $this->cage(['document_date' => '2026-11-02']);
        foreach (['2026-10-26', '2026-10-27', '2026-11-02'] as $date) {
            OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => $date, 'date_correction_reason' => 'Tanggal sesuai dokumen uji']);
        }
        foreach ([InboundData::class, OutboundData::class] as $pageClass) {
            $page = Livewire::test($pageClass)->filterTable('date', ['from' => '2026-10-27', 'until' => '2026-11-02'])
                ->assertCountTableRecords(2)->callAction('exportCsv')->assertFileDownloaded();
            $csv = base64_decode($page->effects['download']['content']);
            $this->assertStringContainsString('2026-10-27', $csv);
            $this->assertStringNotContainsString('2026-10-26', $csv);
            $page->filterTable('date', ['from' => '2026-11-02', 'until' => null])->assertCountTableRecords(1)
                ->filterTable('date', ['from' => null, 'until' => '2026-10-26'])->assertCountTableRecords(1)
                ->filterTable('date', ['from' => '2026-11-02', 'until' => '2026-10-27'])
                ->assertCountTableRecords(0)->assertSee('Tanggal akhir harus sama atau setelah tanggal awal.')
                ->callAction('exportCsv')->assertFileDownloaded();
            $this->assertCount(1, array_filter(explode("\n", trim(base64_decode($page->effects['download']['content'])))));
            $page->filterTable('date', ['from' => '2026-02-30', 'until' => null])->assertCountTableRecords(0)
                ->assertSee('Tanggal awal tidak valid.')
                ->call('removeTableFilters')->assertCountTableRecords(3)->assertDontSee('Tanggal awal tidak valid.');
        }
    }

    public function test_home_forklift_summary_excludes_completed_resolved_and_draft_work(): void
    {
        $operator = User::factory()->forkliftDriver()->create(['name' => 'Operator Ringkasan']);
        $create = function (string $status = 'proses', bool $done = false, bool $claim = false) use ($operator) {
            $cage = $this->cage();
            $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today(), 'status' => $status]);
            $line = $order->lines()->create(['product_id' => $this->product->id, 'qty_diminta' => 2, 'uom' => 'dus']);

            return $order->picks()->create(['outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 2,
                'picked_at' => $done ? now() : null, 'gateout_at' => $done ? now() : null,
                'pda_device_id' => $claim ? (string) Str::uuid() : null,
                'pda_user_id' => $claim ? $operator->id : null, 'pda_claimed_at' => $claim ? now()->subHours(2) : null]);
        };
        $claimed = $create(claim: true);
        $blocked = $create();
        $resolved = $create();
        foreach ([$blocked, $resolved] as $pick) {
            $pick->issues()->create(['event_id' => (string) Str::uuid(), 'payload_hash' => str_repeat('a', 64),
                'cage_id' => $pick->cage_id, 'cage_code' => $pick->cage->cage_id, 'order_no' => $pick->outboundOrder->no,
                'user_id' => $operator->id, 'device_id' => (string) Str::uuid(),
                'reason' => 'Cage tidak sesuai kondisi fisik', 'occurred_at' => now(), 'resolved_at' => $pick->id === $resolved->id ? now() : null]);
        }
        $create(done: true, claim: true);
        $create(status: 'draft', claim: true);
        $widget = Livewire::test(AttentionWidget::class)->assertSee('Operator Ringkasan')->assertSee('Cage tidak sesuai kondisi fisik');
        $summary = $widget->instance()->forkliftAttention;
        $this->assertSame(1, $summary['issues']);
        $this->assertSame(1, $summary['claimed']);
        $this->assertSame(2, $summary['total']);
        $this->assertSame([$blocked->id, $claimed->id], $summary['tasks']->pluck('id')->all());
        $claimed->update(['picked_at' => now(), 'gateout_at' => now()]);
        $widget->call('$refresh');
        $this->assertSame(0, $widget->instance()->forkliftAttention['claimed']);
    }

    public function test_vehicle_reminder_does_not_make_vehicle_required(): void
    {
        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today()]);
        Livewire::test(OutboundData::class)->assertSee('Lengkapi sebelum pemuatan.');
        Livewire::test(OutboundWork::class, ['order' => $order->id])
            ->assertSee('Nomor kendaraan belum diisi. Lengkapi sebelum pemuatan.')
            ->set('data.no_kendaraan', 'B-1234-KCS')->assertDontSee('Nomor kendaraan belum diisi. Lengkapi sebelum pemuatan.')
            ->set('data.no_kendaraan', '')->assertSee('Nomor kendaraan belum diisi. Lengkapi sebelum pemuatan.');
    }
}
