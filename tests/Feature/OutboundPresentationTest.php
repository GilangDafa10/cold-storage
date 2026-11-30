<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\LaporanOutbound;
use App\Filament\Pages\OutboundData;
use App\Filament\Pages\OutboundWork;
use App\Filament\Pages\PickList;
use App\Filament\Pages\ScanGateOut;
use App\Filament\Pages\ScanPick;
use App\Filament\Resources\OutboundOrderResource\Pages\ListOutboundOrders;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\User;
use App\Services\GateOutService;
use App\Services\PartialPickService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OutboundPresentationTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(int $quantity = 10): Pick
    {
        $customer = Customer::create(['kode' => 'OUT-UI', 'nama' => 'Pelanggan privat']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU-UI', 'deskripsi' => 'Produk uji', 'uom' => 'dus', 'berat_per_dus' => 20]);
        $pallet = PalletType::create(['nama' => 'Palet UI', 'tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'OUT-UI-001', 'barcode' => 'OUT-UI-001', 'pallet_type_id' => $pallet->id]);
        $inbound = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);
        $location = Location::create(['kode' => 'OUT-LOC', 'chamber' => 'A']);
        $cage = Cage::create([
            'cage_asset_id' => $asset->id, 'customer_id' => $customer->id, 'product_id' => $product->id,
            'inbound_id' => $inbound->id, 'pallet_type_id' => $pallet->id, 'location_id' => $location->id,
            'jumlah_dus_awal' => 20, 'jumlah_dus_sisa' => 20, 'gross_kg' => 420, 'tare_kg' => 20, 'net_kg' => 400,
            'lot_no' => 'OUT-UI', 'status' => CageStatus::STORED, 'stock_status' => 'Normal', 'tgl_masuk' => today()->subDays(5),
        ]);
        $order = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today(), 'status' => 'proses']);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $product->id, 'qty_diminta' => $quantity, 'uom' => 'dus']);

        return Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => $quantity]);
    }

    public function test_order_actions_remain_accessible_inside_the_row_drawer(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $pick = $this->fixture();
        Livewire::test(ListOutboundOrders::class)
            ->assertTableActionExists('pickList')
            ->assertTableActionExists('edit')
            ->assertTableActionExists('delete')
            ->assertDontSee('aria-label="Aksi lainnya"', false)
            ->mountTableAction('recordDetails', $pick->outboundOrder)
            ->assertTableActionMounted('recordDetails');
    }

    public function test_data_create_action_opens_work_without_creating_empty_order(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $page = Livewire::test(ListOutboundOrders::class)->assertActionHasLabel('create', 'Input Outbound');
        $this->assertSame(OutboundWork::getUrl(), $page->instance()->getAction('create')->getUrl());
        $this->assertSame(0, OutboundOrder::count());
    }

    public function test_shipping_date_search_and_reset_follow_status_tabs(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $pick = $this->fixture();
        $other = OutboundOrder::create(['customer_id' => $pick->outboundOrder->customer_id, 'tanggal' => today()->subDay()]);
        Livewire::test(ListOutboundOrders::class)
            ->filterTable('tanggal', ['value' => today()->toDateString()])
            ->assertCanSeeTableRecords([$pick->outboundOrder])->assertCanNotSeeTableRecords([$other])
            ->searchTable('TIDAK-ADA')->assertCanNotSeeTableRecords([$pick->outboundOrder])
            ->call('resetOutboundFilters')->assertCanSeeTableRecords([$pick->outboundOrder, $other]);
    }

    public function test_delivery_note_opens_as_preview_inside_drawer(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $pick = $this->fixture();
        Livewire::test(ListOutboundOrders::class)
            ->mountTableAction(['recordDetails', 'cetakSuratJalan'], $pick->outboundOrder)
            ->assertSee('wms-inbound-document-frame', false)->assertSee('srcdoc=', false)->assertSee('Surat Jalan');
    }

    public function test_loading_truck_has_no_printable_note_in_other_outbound_screens(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);
        $pick = $this->fixture();
        $order = $pick->outboundOrder;
        $order->update(['quick_load_state' => 'open', 'dock_finalization' => true, 'dispatch_user_id' => $user->id]);
        $pick->update(['picked_at' => now(), 'gateout_at' => now()]);

        Livewire::test(ListOutboundOrders::class)->assertTableActionHidden('cetakSuratJalan', $order);
        Livewire::test(LaporanOutbound::class)->assertTableActionDisabled('suratJalan', $pick->fresh());
        Livewire::test(OutboundData::class)
            ->assertSee($order->no)
            ->assertDontSee(route('outbound-orders.delivery-note', $order), false);
    }

    public function test_allocation_summary_covers_all_rows_and_resets_when_switching_order(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $pick = $this->fixture(1);
        foreach (range(1, 11) as $i) {
            Pick::create([
                'outbound_id' => $pick->outbound_id, 'outbound_line_id' => $pick->outbound_line_id,
                'cage_id' => $pick->cage_id, 'dus_rencana' => 1,
                'picked_at' => $i <= 2 ? now() : null, 'gateout_at' => $i === 1 ? now() : null,
            ]);
        }
        $page = Livewire::test(PickList::class)->set('outboundOrderId', $pick->outbound_id);
        $this->assertSame(['dus' => 12, 'kg' => 0.0, 'pending' => 10, 'ready' => 1, 'out' => 1], $page->instance()->allocationSummary);
        $page->assertDontSee('wms-pick-table-single-page', false)
            ->set('tableRecordsPerPage', 25)
            ->assertSee('wms-pick-table-single-page', false);
        $page->call('selectOrder', null);
        $this->assertSame(['dus' => 0, 'kg' => 0, 'pending' => 0, 'ready' => 0, 'out' => 0], $page->instance()->allocationSummary);
    }

    public function test_driver_partial_pick_steps_keep_stock_unchanged_until_reweigh_is_confirmed(): void
    {
        $this->actingAs(User::factory()->forkliftDriver()->create());
        $pick = $this->fixture();
        Livewire::test(ScanPick::class)
            ->assertSee('wms-compact-queue-list', false)
            ->assertDontSee('Pelanggan privat')
            ->call('scan', 'OUT-UI-001')->assertSet('step', 'confirm-dus')
            ->assertSee('for="pick-dus-actual"', false)
            ->set('dusAktual', 10)->call('confirmDus')->call('savePick')->assertSet('step', 'reweigh')
            ->assertSee('for="pick-gross-remaining"', false)
            ->call('cancelReweigh')->assertSet('step', 'confirm-dus');
        $this->assertNull($pick->fresh()->picked_at);
        $this->assertSame(20, $pick->cage->fresh()->jumlah_dus_sisa);
    }

    public function test_gate_reads_departure_history_after_admin_reconciles_legacy_pick(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $pick = $this->fixture(20);
        app(PartialPickService::class)->execute($pick, 20, null, auth()->user());
        app(GateOutService::class)->execute('OUT-UI-001', auth()->user());
        $this->actingAs(User::factory()->gateSecurity()->create());
        Livewire::test(ScanGateOut::class)->call('setMonitorStage', 'out')->assertSee('OUT-UI-001')->assertSee('Selesai dimuat')->assertDontSee('Konfirmasi Keluar Sekarang');
        $this->assertNotNull($pick->fresh()->gateout_at);
        $this->assertSame(CageStatus::OUT, $pick->cage->fresh()->status);
    }
}
