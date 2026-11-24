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
use App\Services\OperationalDataQuery;
use App\Services\OutboundDispatchService;
use App\Services\PdaPickService;
use App\Services\PickOverrideService;
use App\Services\StockReservationService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class OutboundDispatchTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Customer $customer;

    private Product $product;

    private Cage $cage;

    protected function setUp(): void
    {
        parent::setUp();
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

    public function test_save_automatically_allocates_without_reducing_physical_stock_and_is_idempotent(): void
    {
        $service = app(OutboundDispatchService::class);
        $token = (string) Str::uuid();
        $order = $service->save(null, $this->data(), $this->admin, $token);
        $this->assertSame($order->id, $service->save(null, $this->data(), $this->admin, $token)->id);
        $this->assertTrue($order->dock_finalization);
        $this->assertSame('proses', $order->status);
        $this->assertSame(1, OutboundOrder::count());
        $this->assertSame(1, Pick::count());
        $this->assertSame($this->cage->id, $order->picks()->sole()->cage_id);
        $this->assertSame(CageStatus::STORED, $this->cage->fresh()->status);
        $this->assertSame(10, $this->cage->fresh()->jumlah_dus_sisa);
    }

    public function test_shortage_rolls_back_order_and_partial_reservations(): void
    {
        try {
            app(OutboundDispatchService::class)->save(null, $this->data(11), $this->admin, (string) Str::uuid());
            $this->fail('Shortage accepted');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('kurang 1 dus', implode(' ', array_merge(...array_values($e->errors()))));
        }
        $this->assertSame(0, OutboundOrder::count());
        $this->assertSame(0, Pick::count());
    }

    public function test_two_orders_cannot_reserve_the_same_cartons(): void
    {
        app(OutboundDispatchService::class)->save(null, $this->data(7), $this->admin, (string) Str::uuid());
        try {
            app(OutboundDispatchService::class)->save(null, $this->data(4), $this->admin, (string) Str::uuid());
            $this->fail('Over-reservation accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('lines', $e->errors());
        }
        $this->assertSame(1, OutboundOrder::count());
        $this->assertSame(7, (int) Pick::sum('dus_rencana'));
    }

    public function test_work_form_creates_order_and_keeps_context_on_same_screen(): void
    {
        Livewire::test(OutboundWork::class)->fillForm($this->data(5))->call('save')->assertHasNoFormErrors()
            ->assertSet('orderId', OutboundOrder::sole()->id)->assertSee('Tugas Forklift')->assertSee('D-0001')
            ->assertSee('1 tugas tersedia di Forklift')->assertSeeHtml('data-testid="outbound-save-success"')
            ->assertActionMounted('savedOrder')->assertSee('PT Dispatch')->assertSee('Jakarta')->assertSee('B 1234 QA')
            ->call('newOrder')->assertSet('saveMessage', null)->assertDontSeeHtml('data-testid="outbound-save-success"');
        $this->assertSame(5, Pick::sole()->dus_rencana);
    }

    public function test_data_drawer_switches_between_edit_and_tasks_without_losing_unsaved_input_or_filters(): void
    {
        $order = app(OutboundDispatchService::class)->save(null, $this->data(5), $this->admin, (string) Str::uuid());
        $row = OperationalDataQuery::outbound()->where('order_id', $order->id)->firstOrFail();
        $page = Livewire::test(OutboundData::class)->filterTable('customer_id', $this->customer->id)
            ->set('tableSearch', $order->no)
            ->mountAction('editDataOrder', ['row' => $row->id])
            ->set('mountedActionsData.0.tujuan', 'Bandung belum disimpan')
            ->call('toggleOutboundTasks')->assertSet('showOrderTasks', true)
            ->assertSee('Proses outbound')->assertSee('Tugas Forklift')->assertSee('D-0001')
            ->assertSee('Edit order')->assertSeeHtml('data-testid="outbound-process-drawer"')->assertNoRedirect()
            ->call('$refresh')->assertSet('mountedActionsData.0.tujuan', 'Bandung belum disimpan');
        $this->assertNull($page->instance()->getMountedAction()->getModalSubmitAction());
        $page->call('toggleOutboundTasks')->assertSet('showOrderTasks', false)
            ->assertActionDataSet(['tujuan' => 'Bandung belum disimpan'])->assertNoRedirect()
            ->unmountAction()->assertSet('tableSearch', $order->no)
            ->assertSet('tableFilters.customer_id.value', $this->customer->id);
        $this->assertSame('Jakarta', $order->fresh()->tujuan);
        $this->assertSame(10, $this->cage->fresh()->jumlah_dus_sisa);
    }

    public function test_task_operator_shows_the_active_pda_owner_then_the_exit_recorder(): void
    {
        $order = app(OutboundDispatchService::class)->save(null, $this->data(5), $this->admin, (string) Str::uuid());
        $pick = $order->picks()->sole();
        $work = Livewire::withQueryParams(['order' => $order->id])->test(OutboundWork::class)
            ->assertSeeHtml('<dt>Operator</dt><dd>—</dd>');

        $driver = User::factory()->forkliftDriver()->create(['name' => 'Operator Kamar Uji', 'forklift_zone' => 'room']);
        app(PdaPickService::class)->claim($pick, $driver, (string) Str::uuid());
        $work->call('$refresh')->assertSeeHtml('<dt>Operator</dt><dd>Operator Kamar Uji</dd>');

        $row = OperationalDataQuery::outbound()->where('order_id', $order->id)->firstOrFail();
        Livewire::test(OutboundData::class)->mountAction('editDataOrder', ['row' => $row->id])
            ->call('toggleOutboundTasks')->assertSeeHtml('<dt>Operator</dt><dd>Operator Kamar Uji</dd>');

        // A previously accepted PDA event can leave its owner on the pick after release.
        $pick->refresh()->update(['pda_device_id' => null, 'pda_claim_token' => null]);
        $work->call('$refresh')->assertSeeHtml('<dt>Operator</dt><dd>—</dd>');

        $recorder = User::factory()->admin()->create(['name' => 'Petugas Keluar Uji']);
        $pick->update(['gateout_at' => now(), 'gateout_by' => $recorder->id]);
        $work->call('$refresh')->assertSeeHtml('<dt>Operator</dt><dd>Petugas Keluar Uji</dd>');
    }

    public function test_data_drawer_saves_order_details_after_switching_back_from_tasks(): void
    {
        $order = app(OutboundDispatchService::class)->save(null, $this->data(5), $this->admin, (string) Str::uuid());
        $row = OperationalDataQuery::outbound()->where('order_id', $order->id)->firstOrFail();
        Livewire::test(OutboundData::class)->mountAction('editDataOrder', ['row' => $row->id])
            ->set('mountedActionsData.0.tujuan', 'Bandung')
            ->call('toggleOutboundTasks')->call('toggleOutboundTasks')
            ->call('callMountedAction')->assertHasNoFormErrors()->assertNoRedirect();
        $this->assertSame('Bandung', $order->fresh()->tujuan);
        $this->assertSame(5, $order->picks()->sole()->dus_rencana);
        $this->assertSame(10, $this->cage->fresh()->jumlah_dus_sisa);
    }

    public function test_process_mode_cannot_submit_the_hidden_edit_form(): void
    {
        $order = app(OutboundDispatchService::class)->save(null, $this->data(5), $this->admin, (string) Str::uuid());
        $row = OperationalDataQuery::outbound()->where('order_id', $order->id)->firstOrFail();
        Livewire::test(OutboundData::class)->mountAction('editDataOrder', ['row' => $row->id])
            ->call('toggleOutboundTasks')->call('callMountedAction')->assertForbidden();
        $this->assertSame('Jakarta', $order->fresh()->tujuan);
        $this->assertSame(1, $order->picks()->count());
    }

    #[TestWith(['weighPartial'])]
    #[TestWith(['confirmLoading'])]
    public function test_process_drawer_cannot_open_a_task_from_another_order(string $action): void
    {
        $service = app(OutboundDispatchService::class);
        $order = $service->save(null, $this->data(5), $this->admin, (string) Str::uuid());
        $other = $service->save(null, $this->data(3), $this->admin, (string) Str::uuid());
        $row = OperationalDataQuery::outbound()->where('order_id', $order->id)->firstOrFail();
        $page = Livewire::test(OutboundData::class)->mountAction('editDataOrder', ['row' => $row->id])
            ->call('toggleOutboundTasks');
        try {
            $page->call('mountAction', $action, ['pick' => $other->picks()->sole()->id]);
            $this->fail('Task from another order was accepted');
        } catch (ModelNotFoundException $exception) {
            $this->assertSame(Pick::class, $exception->getModel());
        }
        $this->assertSame(10, $this->cage->fresh()->jumlah_dus_sisa);
    }

    public function test_primary_sku_selector_updates_the_real_request_line_and_saves_without_duplicate_fields(): void
    {
        $page = Livewire::test(OutboundWork::class)
            ->set('data.customer_id', $this->customer->id)
            ->set('data.primary_product_id', $this->product->id);
        $key = array_key_first($page->get('data.lines'));
        $page->assertSet('data.lines.'.$key.'.product_id', $this->product->id)
            ->set('data.lines.'.$key.'.qty_diminta', 5)
            ->assertSee('5 dus')->call('save')->assertHasNoFormErrors();
        $this->assertSame($this->product->id, OutboundOrder::sole()->lines()->sole()->product_id);
        $this->assertSame(5, Pick::sole()->dus_rencana);
        $this->assertArrayNotHasKey('primary_product_id', $page->instance()->form->getState());
        $page->call('newOrder')->assertSet('data.primary_product_id', null)->assertSet('orderId', null);
    }

    public function test_preview_keeps_mixed_units_separate_and_hydrates_the_primary_sku_from_existing_lines(): void
    {
        $other = Product::create(['customer_id' => $this->customer->id, 'kode' => 'UDANG', 'deskripsi' => 'Udang', 'uom' => 'ton']);
        $data = $this->data(2);
        $data['lines'][] = ['product_id' => $other->id, 'qty_diminta' => .05, 'uom' => 'ton'];
        $page = Livewire::test(OutboundWork::class)->fillForm($data)->assertSet('data.primary_product_id', $this->product->id);
        $preview = $page->instance()->dispatchPreview;
        $this->assertSame('2 dus · 0,05 ton', $preview['total']);
        $this->assertSame(2, $preview['sku_count']);
        $this->assertCount(2, $preview['items']);
        $this->assertSame(0, OutboundOrder::count());
        $this->assertSame(0, Pick::count());
    }

    public function test_removing_first_request_promotes_next_sku_and_customer_change_resets_it(): void
    {
        $other = Product::create(['customer_id' => $this->customer->id, 'kode' => 'UDANG', 'deskripsi' => 'Udang', 'uom' => 'kg']);
        $data = $this->data(2);
        $data['lines'][] = ['product_id' => $other->id, 'qty_diminta' => 5, 'uom' => 'kg'];
        $page = Livewire::test(OutboundWork::class)->fillForm($data);
        $first = array_key_first($page->get('data.lines'));
        $page->callFormComponentAction('lines', 'delete', arguments: ['item' => $first])
            ->assertSet('data.primary_product_id', $other->id);
        $this->assertCount(1, $page->get('data.lines'));
        $customer = Customer::create(['kode' => 'OTHER', 'nama' => 'PT Other']);
        $page->set('data.customer_id', $customer->id)->assertSet('data.primary_product_id', null);
        $this->assertNull(collect($page->get('data.lines'))->first()['product_id']);
    }

    public function test_loading_existing_multi_sku_order_keeps_primary_selection_and_line_identities(): void
    {
        $order = app(OutboundDispatchService::class)->save(null, $this->data(5), $this->admin, (string) Str::uuid());
        $other = Product::create(['customer_id' => $this->customer->id, 'kode' => 'UDANG', 'deskripsi' => 'Udang', 'uom' => 'kg']);
        $order->lines()->create(['product_id' => $other->id, 'qty_diminta' => 2, 'uom' => 'kg']);
        $page = Livewire::withQueryParams(['order' => $order->id])->test(OutboundWork::class)
            ->assertSet('data.primary_product_id', $this->product->id);
        $this->assertSame($order->lines()->pluck('id')->all(), collect($page->get('data.lines'))->pluck('id')->all());
        $this->assertSame('5 dus · 2 kg', $page->instance()->dispatchPreview['total']);
        $this->assertSame(10, $this->cage->fresh()->jumlah_dus_sisa);
    }

    public function test_work_shows_legacy_service_validation_and_creates_no_order_or_tasks_on_failure(): void
    {
        $this->cage->update(['jumlah_dus_awal' => null, 'jumlah_dus_sisa' => null]);
        Livewire::test(OutboundWork::class)->fillForm($this->data(5))->call('save')
            ->assertHasFormErrors(['lines'])->assertSet('orderId', null)->assertSet('saveMessage', null)
            ->assertSee('Outbound belum tersimpan')->assertSee('Stok SKU ini hanya tercatat dalam berat. Periksa jumlah dus pada stok dan satuan SKU di master sebelum melanjutkan.')
            ->assertSeeHtml('data-testid="outbound-save-errors"')->assertDontSeeHtml('data-testid="outbound-save-success"');
        $this->assertSame(0, OutboundOrder::count());
        $this->assertSame(0, Pick::count());
    }

    public function test_work_shows_missing_form_fields_in_save_feedback(): void
    {
        Livewire::test(OutboundWork::class)->call('save')->assertHasFormErrors(['customer_id'])
            ->assertSee('Outbound belum tersimpan')->assertSeeHtml('data-testid="outbound-save-errors"');
        $this->assertSame(0, OutboundOrder::count());
    }

    public function test_bundled_dropdown_calls_do_not_hide_save_failure_or_success(): void
    {
        foreach ([11, 5] as $quantity) {
            $component = Livewire::test(OutboundWork::class)->fillForm($this->data($quantity));
            $optionCall = ['method' => 'getFormSelectOptions', 'params' => ['data.customer_id'], 'path' => ''];
            $response = $this->postJson('/livewire/update', ['components' => [[
                'snapshot' => json_encode($component->snapshot), 'updates' => [],
                'calls' => [$optionCall, ['method' => 'save', 'params' => [], 'path' => ''], $optionCall],
            ]]])->assertOk();
            $html = $response->json('components.0.effects.html');
            $this->assertNotNull($html, 'Save feedback was suppressed by renderless dropdown calls');
            $this->assertStringContainsString($quantity === 11 ? 'outbound-save-errors' : 'outbound-save-success', $html);
        }
        $this->assertSame(1, OutboundOrder::count());
        $this->assertSame(1, Pick::count());
    }

    private function mixedStock(string $unit = 'kg'): Cage
    {
        $this->product->update(['uom' => $unit, 'berat_per_dus' => 25]); // Nominal differs from weighed cage: never use it for new kg allocation.
        $this->cage->update(['jumlah_dus_awal' => 5, 'jumlah_dus_sisa' => 5, 'net_kg' => 35, 'gross_kg' => 55, 'tgl_masuk' => today()->subDays(5)]);
        $asset = CageAsset::create(['kode' => 'D-0002', 'barcode' => 'D-0002', 'pallet_type_id' => $this->cage->pallet_type_id]);
        $location = Location::create(['kode' => '1-01-02', 'chamber' => '1', 'baris' => '01', 'kolom' => 2, 'kapasitas' => 12]);
        $loose = $this->cage->replicate();
        $loose->fill(['cage_asset_id' => $asset->id, 'location_id' => $location->id, 'jumlah_dus_awal' => null, 'jumlah_dus_sisa' => null, 'net_kg' => 30, 'gross_kg' => 50, 'tgl_masuk' => today()->subDay()])->save();

        return $loose;
    }

    public function test_mixed_kg_request_reserves_cartons_and_loose_weight_in_one_fifo_order(): void
    {
        $loose = $this->mixedStock();
        $data = $this->data(50);
        $data['lines'][0]['uom'] = 'kg';
        Livewire::test(OutboundWork::class)->fillForm($data)->call('save')->assertHasNoFormErrors()
            ->assertSee('2 tugas tersedia di Forklift')->assertSee('estimasi 35.00 kg');
        $picks = Pick::orderBy('id')->get();
        $this->assertSame([$this->cage->id, $loose->id], $picks->pluck('cage_id')->all());
        $this->assertSame(5, $picks[0]->dus_rencana);
        $this->assertSame('35.00', $picks[0]->net_kg_rencana);
        $this->assertNull($picks[1]->dus_rencana);
        $this->assertSame('15.00', $picks[1]->net_kg_rencana);
        $driver = User::factory()->forkliftDriver()->create();
        $tasks = app(PdaPickService::class)->snapshot($driver, (string) Str::uuid())['tasks'];
        $this->assertCount(2, $tasks);
        $this->assertSame('dus', $tasks[0]['unit']);
        $this->assertSame(35.0, $tasks[0]['estimated_kg']);
        $this->assertSame('kg', $tasks[1]['unit']);
        $this->assertSame(5, $this->cage->fresh()->jumlah_dus_sisa);
        $this->assertSame('30.00', $loose->fresh()->net_kg);
    }

    public function test_mixed_kg_fifo_does_not_skip_older_loose_stock_for_cartons(): void
    {
        $loose = $this->mixedStock();
        $loose->update(['tgl_masuk' => today()->subDays(10)]);
        $data = $this->data(50);
        $data['lines'][0]['uom'] = 'kg';
        app(OutboundDispatchService::class)->save(null, $data, $this->admin, (string) Str::uuid());
        $picks = Pick::orderBy('id')->get();
        $this->assertSame([$loose->id, $this->cage->id], $picks->pluck('cage_id')->all());
        $this->assertSame('30.00', $picks[0]->net_kg_rencana);
        $this->assertSame(3, $picks[1]->dus_rencana);
        $this->assertSame('21.00', $picks[1]->net_kg_rencana);
    }

    public function test_mixed_allocation_respects_carton_and_kg_reservations_across_units(): void
    {
        $loose = $this->mixedStock('dus');
        $service = app(OutboundDispatchService::class);
        $service->save(null, $this->data(3), $this->admin, (string) Str::uuid());
        $this->product->update(['uom' => 'kg']);
        $data = $this->data(30);
        $data['lines'][0]['uom'] = 'kg';
        $order = $service->save(null, $data, $this->admin, (string) Str::uuid());
        $this->assertSame(2, $order->picks()->where('cage_id', $this->cage->id)->sole()->dus_rencana);
        $this->assertSame('16.00', $order->picks()->where('cage_id', $loose->id)->sole()->net_kg_rencana);
        $this->assertSame(5, (int) Pick::where('cage_id', $this->cage->id)->sum('dus_rencana'));
        $this->assertSame(5, $this->cage->fresh()->jumlah_dus_sisa);
        $data['lines'][0]['qty_diminta'] = 15;
        try {
            $service->save(null, $data, $this->admin, (string) Str::uuid());
            $this->fail('Reserved stock reused');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('lines', $e->errors());
        }
        $this->assertSame(2, OutboundOrder::count());
        $this->assertSame(3, Pick::count());
    }

    public function test_mixed_weight_fifo_respects_blocked_top_and_rolls_back(): void
    {
        $this->mixedStock();
        $asset = CageAsset::create(['kode' => 'D-0003', 'barcode' => 'D-0003', 'pallet_type_id' => $this->cage->pallet_type_id]);
        $upper = $this->cage->replicate();
        $upper->fill(['cage_asset_id' => $asset->id, 'stack_position' => 2, 'stock_status' => 'Hold', 'tgl_masuk' => today()])->save();
        $data = $this->data(15);
        $data['lines'][0]['uom'] = 'kg';
        try {
            app(OutboundDispatchService::class)->save(null, $data, $this->admin, (string) Str::uuid());
            $this->fail('FIFO skipped blocked older cage');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('terhalang', implode(' ', $e->errors()['lines']));
        }
        $this->assertSame(0, OutboundOrder::count());
        $this->assertSame(0, Pick::count());
    }

    public function test_carton_replacement_updates_weight_estimate_from_replacement_balance(): void
    {
        $this->mixedStock();
        $data = $this->data(10);
        $data['lines'][0]['uom'] = 'kg';
        $order = app(OutboundDispatchService::class)->save(null, $data, $this->admin, (string) Str::uuid());
        $pick = $order->picks()->sole();
        $asset = CageAsset::create(['kode' => 'D-0003', 'barcode' => 'D-0003', 'pallet_type_id' => $this->cage->pallet_type_id]);
        $location = Location::create(['kode' => '1-01-03', 'chamber' => '1', 'baris' => '01', 'kolom' => 3, 'kapasitas' => 12]);
        $replacement = $this->cage->replicate();
        $replacement->fill(['cage_asset_id' => $asset->id, 'location_id' => $location->id, 'net_kg' => 50, 'gross_kg' => 70])->save();
        app(PickOverrideService::class)->replace($pick, $replacement->id, 'Cage awal tidak dapat dimuat');
        $this->assertSame(2, $pick->fresh()->dus_rencana);
        $this->assertSame('20.00', $pick->fresh()->net_kg_rencana);
        $this->assertSame(2, app(StockReservationService::class)->pendingDus([$replacement->id])[$replacement->id]);
    }

    public function test_edit_reallocates_automatically_and_keeps_reservations_on_failed_edit(): void
    {
        $service = app(OutboundDispatchService::class);
        $order = $service->save(null, $this->data(5), $this->admin, (string) Str::uuid());
        $row = $order->lines()->sole()->only(['id', 'product_id', 'qty_diminta', 'uom']);
        $row['qty_diminta'] = 7;
        $data = $this->data();
        $data['lines'] = ['record-'.$row['id'] => $row];
        $service->save($order->id, $data, $this->admin, (string) Str::uuid());
        $this->assertSame(7, Pick::sole()->dus_rencana);
        $data['lines']['record-'.$row['id']]['qty_diminta'] = 11;
        try {
            $service->save($order->id, $data, $this->admin, (string) Str::uuid());
            $this->fail('Short edit accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('lines', $e->errors());
        }
        $this->assertSame(7, Pick::sole()->dus_rencana);
        $this->assertSame('7.00', $order->lines()->sole()->qty_diminta);
    }

    public function test_claimed_pda_task_cannot_be_erased_by_editing_order(): void
    {
        $order = app(OutboundDispatchService::class)->save(null, $this->data(5), $this->admin, (string) Str::uuid());
        $driver = User::factory()->forkliftDriver()->create();
        $pick = Pick::sole();
        app(PdaPickService::class)->claim($pick, $driver, (string) Str::uuid());
        $data = $this->data(6);
        $row = $order->lines()->sole();
        $data['lines'][0]['id'] = $row->id;
        try {
            app(OutboundDispatchService::class)->save($order->id, $data, $this->admin, (string) Str::uuid());
            $this->fail('Claim erased');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('data.lines', $e->errors());
        }
        $this->assertSame($pick->id, Pick::sole()->id);
        $this->assertNotNull($pick->fresh()->pda_claim_token);
    }

    public function test_non_normal_and_expired_stock_cannot_be_allocated(): void
    {
        foreach ([['stock_status' => 'Hold'], ['stock_status' => 'Damaged'], ['stock_status' => 'Normal', 'expiry_date' => today()->subDay()]] as $state) {
            $this->cage->update($state);
            try {
                app(OutboundDispatchService::class)->save(null, $this->data(), $this->admin, (string) Str::uuid());
                $this->fail('Ineligible allocated');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('lines', $e->errors());
            }
        }
        $this->assertSame(0, Pick::count());
    }

    public function test_weight_only_ton_order_does_not_require_cartons(): void
    {
        $this->product->update(['uom' => 'ton', 'berat_per_dus' => null]);
        $this->cage->update(['jumlah_dus_awal' => null, 'jumlah_dus_sisa' => null]);
        $data = $this->data();
        $data['lines'][0]['qty_diminta'] = .05;
        $data['lines'][0]['uom'] = 'ton';
        $order = app(OutboundDispatchService::class)->save(null, $data, $this->admin, (string) Str::uuid());
        $this->assertSame('50.00', $order->picks()->sole()->net_kg_rencana);
        $this->assertNull(Pick::sole()->dus_rencana);
    }

    public function test_active_legacy_order_keeps_its_pda_claim_and_can_correct_shipping_details(): void
    {
        $order = app(OutboundDispatchService::class)->save(null, $this->data(5), $this->admin, (string) Str::uuid());
        $order->update(['dock_finalization' => false]);
        $pick = $order->picks()->sole();
        $driver = User::factory()->forkliftDriver()->create();
        $task = app(PdaPickService::class)->claim($pick, $driver, (string) Str::uuid());
        $data = $this->data(5);
        $data['lines'][0]['id'] = $order->lines()->sole()->id;
        $data['tujuan'] = 'Tujuan diperbaiki';
        $saved = app(OutboundDispatchService::class)->save($order->id, $data, $this->admin, (string) Str::uuid());
        $this->assertFalse($saved->dock_finalization);
        $this->assertSame('Tujuan diperbaiki', $saved->tujuan);
        $this->assertSame($task['claim_token'], $pick->fresh()->pda_claim_token);
        $this->assertSame(1, Pick::count());
    }

    public function test_work_handles_reported_issue_without_separate_pick_list_screen(): void
    {
        $order = app(OutboundDispatchService::class)->save(null, $this->data(5), $this->admin, (string) Str::uuid());
        $pick = $order->picks()->sole();
        $pick->issues()->create(['event_id' => (string) Str::uuid(), 'payload_hash' => str_repeat('a', 64), 'cage_id' => $pick->cage_id, 'user_id' => $this->admin->id, 'device_id' => (string) Str::uuid(), 'reason' => 'Akses lokasi terhalang', 'occurred_at' => now(), 'cage_code' => $this->cage->cage_id, 'order_no' => $order->no]);
        Livewire::withQueryParams(['order' => $order->id])->test(OutboundWork::class)
            ->callAction('handleIssue', arguments: ['pick' => $pick->id], data: ['mode' => 'resolve', 'reason' => 'Akses lokasi sudah dibuka'])
            ->assertHasNoActionErrors();
        $this->assertNotNull($pick->issues()->sole()->resolved_at);
        $this->assertNull($pick->fresh()->picked_at);
    }

    public function test_release_action_preserves_unsaved_order_and_rejects_a_changed_claim(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $this->actingAs($supervisor);
        $order = app(OutboundDispatchService::class)->save(null, $this->data(), $supervisor, (string) Str::uuid());
        $pick = $order->picks()->sole();
        $token = (string) Str::uuid();
        $pick->update(['pda_device_id' => (string) Str::uuid(), 'pda_claim_token' => $token]);
        $before = $order->fresh()->getAttributes();
        $page = Livewire::withQueryParams(['order' => $order->id])->test(OutboundWork::class)
            ->set('data.tujuan', 'Belum disimpan')
            ->mountAction('releasePda', ['pick' => $pick->id]);
        $replacement = (string) Str::uuid();
        $pick->update(['pda_claim_token' => $replacement]);
        $page->setActionData(['reason' => 'Kunci perlu ditinjau'])
            ->callMountedAction()->assertHasActionErrors(['reason']);
        $this->assertSame($replacement, $pick->fresh()->pda_claim_token);
        $page->unmountAction()->mountAction('releasePda', ['pick' => $pick->id])
            ->setActionData(['reason' => 'Kunci sudah ditinjau'])
            ->callMountedAction()->assertHasNoActionErrors()->assertSet('data.tujuan', 'Belum disimpan');
        $this->assertNull($pick->fresh()->pda_device_id);
        $this->assertSame($before, $order->fresh()->getAttributes());
        $this->assertSame(100.0, (float) $this->cage->fresh()->net_kg);
    }

    public function test_forklift_and_gate_cannot_access_work_or_create_orders(): void
    {
        foreach (['forklift_driver', 'gate_security'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->get(OutboundWork::getUrl())->assertForbidden();
        }
    }
}
