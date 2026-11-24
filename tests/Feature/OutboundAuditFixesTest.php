<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\OutboundData;
use App\Filament\Pages\OutboundWork;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\User;
use App\Services\AdminDockService;
use App\Services\OperationalDataQuery;
use App\Services\OutboundDispatchService;
use App\Services\OutboundOrderEditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class OutboundAuditFixesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Customer $customer;

    private Product $product;

    private Cage $cage;

    protected function setUp(): void
    {
        parent::setUp();
        if ($path = getenv('OUTBOUND_CANDIDATE_VIEWS')) {
            app('view')->getFinder()->prependLocation($path);
        }
        $this->withoutVite();
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
        $this->customer = Customer::create(['kode' => 'DISPATCH', 'nama' => 'PT Dispatch', 'fifo_mode' => 'strict']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'IKAN', 'deskripsi' => 'Ikan', 'uom' => 'dus', 'berat_per_dus' => 10]);
        $pallet = PalletType::create(['nama' => 'Dispatch', 'tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'D-0001', 'barcode' => 'D-0001', 'pallet_type_id' => $pallet->id]);
        $inbound = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today()]);
        $location = Location::create(['kode' => '1-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 12]);
        $this->cage = Cage::create(['customer_id' => $this->customer->id, 'product_id' => $this->product->id, 'inbound_id' => $inbound->id, 'cage_asset_id' => $asset->id, 'pallet_type_id' => $pallet->id, 'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100, 'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'lot_no' => 'LOT-D', 'tgl_masuk' => today()->subDay(), 'status' => CageStatus::STORED, 'stock_status' => 'Normal', 'location_id' => $location->id, 'stack_position' => 1, 'placed_at' => now()]);
    }

    private function data(int $qty = 10): array
    {
        return ['customer_id' => $this->customer->id, 'tujuan' => 'Jakarta', 'no_kendaraan' => 'B 1234 QA', 'lines' => [['product_id' => $this->product->id, 'qty_diminta' => $qty, 'uom' => 'dus']]];
    }

    private function order(int $quantity = 5): OutboundOrder
    {
        return app(OutboundDispatchService::class)->save(null, $this->data($quantity), $this->admin, (string) Str::uuid());
    }

    public function test_saved_session_order_reloads_current_data_and_new_drafts_remain_available(): void
    {
        $page = Livewire::test(OutboundWork::class)->fillForm($this->data())->call('save')->assertHasNoFormErrors();
        $order = OutboundOrder::firstOrFail();
        $order->update(['tujuan' => 'Tujuan terbaru']);
        Livewire::test(OutboundWork::class)->assertSet('data.tujuan', 'Tujuan terbaru');
        $page->call('newOrder')->fillForm(['customer_id' => $this->customer->id])->set('data.tujuan', 'Draft belum disimpan');
        Livewire::test(OutboundWork::class)->assertSet('data.tujuan', 'Draft belum disimpan')->assertSet('orderId', null);
    }

    public function test_work_rejects_stale_shipping_without_losing_input_or_reservations(): void
    {
        $order = $this->order();
        $page = Livewire::withQueryParams(['order' => $order->id])->test(OutboundWork::class)->set('data.tujuan', 'Isian saya');
        $order->update(['tujuan' => 'Koreksi operator lain']);
        $page->call('save')->assertHasFormErrors(['edit_revision'])->assertSet('data.tujuan', 'Isian saya');
        $this->assertSame('Koreksi operator lain', $order->fresh()->tujuan);
        $this->assertSame(5, (int) $order->picks()->sum('dus_rencana'));
    }

    public function test_drawer_rejects_stale_shipping_and_reopening_can_save_current_revision(): void
    {
        $order = $this->order();
        $row = OperationalDataQuery::outbound()->where('order_id', $order->id)->firstOrFail();
        $page = Livewire::test(OutboundData::class)->mountAction('editDataOrder', ['row' => $row->id]);
        $order->update(['tujuan' => 'Koreksi operator lain']);
        $page->set('mountedActionsData.0.tujuan', 'Isian saya')->call('callMountedAction')->assertHasErrors(['mountedActionsData.0.edit_revision'])->assertNotified('Order diperbarui operator lain');
        $this->assertSame('Koreksi operator lain', $order->fresh()->tujuan);
        $page->unmountAction()->mountAction('editDataOrder', ['row' => $row->id])->set('mountedActionsData.0.tujuan', 'Perubahan setelah periksa')->call('callMountedAction')->assertHasNoFormErrors();
        $this->assertSame('Perubahan setelah periksa', $order->fresh()->tujuan);
    }

    public function test_drawer_rejects_fractional_cartons_atomically(): void
    {
        $order = $this->order();
        $line = $order->lines()->firstOrFail();
        $row = OperationalDataQuery::outbound()->where('order_id', $order->id)->firstOrFail();
        Livewire::test(OutboundData::class)->mountAction('editDataOrder', ['row' => $row->id])
            ->set('mountedActionsData.0.lines.record-'.$line->id.'.qty_diminta', 1.5)->call('callMountedAction')
            ->assertHasErrors(['mountedActionsData.0.lines.record-'.$line->id.'.qty_diminta']);
        $this->assertSame('5.00', $line->fresh()->qty_diminta);
        $this->assertSame(5, (int) $order->picks()->sum('dus_rencana'));
    }

    public function test_decimal_kg_is_allowed_but_more_than_two_decimal_places_is_rejected(): void
    {
        $order = $this->order();
        $line = $order->lines()->firstOrFail();
        $line->product->update(['uom' => 'kg']);
        $input = ['lines' => ['record-'.$line->id => ['id' => $line->id, 'product_id' => $line->product_id, 'uom' => 'kg', 'qty_diminta' => 12.25]]];
        app(OutboundOrderEditService::class)->save($order, $input);
        $this->assertSame('12.25', $line->fresh()->qty_diminta);
        $input['lines']['record-'.$line->id]['qty_diminta'] = 12.251;
        $this->expectException(ValidationException::class);
        app(OutboundOrderEditService::class)->save($order, $input);
    }

    public function test_card_table_and_filter_share_every_operational_stage(): void
    {
        $order = $this->order();
        $pick = $order->picks()->firstOrFail();
        $states = [
            [false, [], 'Siap dimuat'],
            [false, ['pda_device_id' => 'fixture-device'], 'Disiapkan di PDA'],
            [false, ['pda_device_id' => null, 'picked_at' => now()], 'Perlu rekonsiliasi Admin'],
            [true, ['picked_at' => null], 'Menunggu Forklift Kamar'],
            [true, ['room_prepared_at' => now()], 'Menunggu timbang Admin'],
            [true, ['admin_weighed_at' => now(), 'picked_at' => now()], 'Sudah ditimbang · menunggu muat'],
            [true, ['gateout_at' => now()], 'Sudah keluar'],
        ];
        foreach ($states as [$zoned, $changes, $expected]) {
            $order->update(['zoned_workflow' => $zoned]);
            $pick->update($changes);
            $this->assertSame($expected, $pick->fresh()->workflowLabel());
            $this->assertSame($expected, OperationalDataQuery::outbound()->where('pick_id', $pick->id)->value('task_status'));
            Livewire::test(OutboundData::class)->filterTable('task_status', $expected)->assertCanSeeTableRecords(OperationalDataQuery::outbound()->where('pick_id', $pick->id)->get());
        }
        $pick->update(['gateout_at' => null, 'admin_weighed_at' => null, 'picked_at' => null, 'dus_rencana' => 10]);
        $this->assertSame('Siap dimuat di Dock', $pick->fresh()->workflowLabel());
        $this->assertSame('Siap dimuat di Dock', OperationalDataQuery::outbound()->where('pick_id', $pick->id)->value('task_status'));
        $pick->update(['dus_rencana' => null, 'net_kg_rencana' => 100]);
        $this->assertSame('Siap dimuat di Dock', $pick->fresh()->workflowLabel());
        $this->assertSame('Siap dimuat di Dock', OperationalDataQuery::outbound()->where('pick_id', $pick->id)->value('task_status'));
        $pick->update(['net_kg_rencana' => 20]);
        $this->assertSame('Menunggu timbang Admin', OperationalDataQuery::outbound()->where('pick_id', $pick->id)->value('task_status'));
    }

    public function test_unresolved_issue_takes_priority_over_weighing_and_claim_status(): void
    {
        $order = $this->order();
        $pick = $order->picks()->firstOrFail();
        $pick->update(['admin_weighed_at' => now(), 'picked_at' => now()]);
        $pick->issues()->create(['payload_hash' => hash('sha256', 'audit-fix'), 'cage_code' => 'D-0001', 'order_no' => $order->no, 'cage_id' => $pick->cage_id, 'user_id' => $this->admin->id, 'device_id' => 'audit-fix', 'event_id' => (string) Str::uuid(), 'reason' => 'Kendala saat muat', 'occurred_at' => now()]);
        $this->assertSame('Kendala', $pick->fresh()->workflowLabel());
        $this->assertSame('Kendala', OperationalDataQuery::outbound()->where('pick_id', $pick->id)->value('task_status'));
    }

    public function test_weighed_source_survives_return_queue_and_later_location_changes(): void
    {
        $order = $this->order();
        $pick = $order->picks()->firstOrFail();
        $source = $pick->cage->location->kode;
        app(AdminDockService::class)->weigh($pick, 5, 70, 'D-0001', null, $this->admin);
        $this->assertSame($source, OperationalDataQuery::outbound()->where('pick_id', $pick->id)->value('location_code'));
        $page = new OutboundWork;
        $page->orderId = $order->id;
        $this->assertSame($source, $page->currentOrder()->picks->first()->source_location_display);
        $other = Location::create(['kode' => '2K-02-02', 'chamber' => '2', 'baris' => '02', 'kolom' => 2]);
        $pick->cage->update(['location_id' => $other->id]);
        $this->assertSame($source, $page->currentOrder()->picks->first()->source_location_display);
    }

    public function test_task_labels_do_not_query_the_parent_once_per_pick(): void
    {
        $order = $this->order();
        $pick = $order->picks()->firstOrFail();
        $profiles = [];
        foreach ([1, 20] as $count) {
            if ($count === 20) {
                foreach (range(2, 20) as $index) {
                    Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $pick->outbound_line_id, 'cage_id' => $pick->cage_id, 'dus_rencana' => 1]);
                }
            }
            $page = new OutboundWork;
            $page->orderId = $order->id;
            DB::enableQueryLog();
            DB::flushQueryLog();
            foreach ($page->currentOrder()->picks as $task) {
                $task->workflowLabel();
            }
            $profiles[] = count(DB::getQueryLog());
            DB::disableQueryLog();
        }
        $this->assertSame($profiles[0], $profiles[1]);
    }

    public function test_incomplete_legacy_order_cannot_be_marked_complete(): void
    {
        $order = $this->order();
        $order->update(['dock_finalization' => false]);
        $this->expectException(ValidationException::class);
        $order->update(['status' => 'selesai']);
    }
}
