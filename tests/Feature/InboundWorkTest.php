<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\InboundWork;
use App\Filament\Resources\CageResource\Pages\ListCages;
use App\Livewire\Pda\Putaway;
use App\Models\ActivityLog;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Setting;
use App\Models\PricingType;
use App\Models\Product;
use App\Models\RateCard;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\FloorLocationService;
use App\Services\InboundIntakeService;
use App\Services\LocationSuggestionService;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InboundWorkTest extends TestCase
{
    use RefreshDatabase;

    private User $supervisor;

    private Customer $customer;

    private Product $product;

    private PalletType $pallet;

    private Location $destination;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->supervisor = User::factory()->supervisor()->create();
        $this->actingAs($this->supervisor);
        $this->customer = Customer::create(['kode' => 'WORK', 'nama' => 'PT Penerimaan Terpadu']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'SKU-WORK', 'deskripsi' => 'Ikan Curah', 'uom' => 'kg']);
        $this->pallet = PalletType::create(['nama' => 'Palet Kerja', 'tare_kg' => 20]);
        $this->destination = Location::create(['kode' => '1-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 2, 'status' => 'normal']);
    }

    private function data(string $code = 'W-0001', array $extra = []): array
    {
        CageAsset::firstOrCreate(['kode' => $code], ['barcode' => $code, 'pallet_type_id' => $this->pallet->id]);

        return array_merge(['customer_id' => $this->customer->id, 'product_id' => $this->product->id,
            'cage_asset_kode' => $code, 'gross_kg' => 320, 'tare_kg' => 20, 'jumlah_dus' => null, 'lot_no' => 'LOT-WORK',
            'stock_status' => 'Normal', 'planned_location_id' => $this->destination->id], $extra);
    }

    public function test_foldable_steps_render_current_summaries_and_reopen_for_new_receipt(): void
    {
        $type = PricingType::create(['nama' => 'Storage Pallet Month', 'unit' => 'Month', 'billing_basis' => 'period_based', 'qty_basis' => 'cage']);
        RateCard::create(['customer_id' => $this->customer->id, 'pricing_type_id' => $type->id, 'tarif' => 1000]);
        $page = Livewire::test(InboundWork::class)
            ->fillForm(['customer_id' => $this->customer->id, 'truck_plate' => 'AE-1324-JMN', 'stock_status' => 'Hold', 'pricing_type_id' => $type->id])
            ->assertSee('1. Data truk')->assertDontSee('— isi sekali')
            ->assertSee('data-testid="inbound-truck-summary"', false)
            ->assertSee('data-testid="inbound-goods-summary"', false)
            ->assertSee('PT Penerimaan Terpadu')->assertSee('AE-1324-JMN')->assertSee('Storage Pallet Month')
            ->assertSee('data-condition="Hold"', false)
            ->assertFormFieldExists('stock_status', fn ($field) => $field->isRequired())
            ->assertFormFieldExists('pricing_type_id', fn ($field) => $field->isRequired());
        $page->call('newReceipt')->assertDispatched('inbound-receipt-reset')
            ->assertSee('Customer belum dipilih')->assertSee('Plat belum diisi')->assertSee('Tarif belum dipilih');
        $this->assertDatabaseCount('cages', 0);
    }

    public function test_location_selectors_follow_real_room_row_and_cell_without_changing_stock(): void
    {
        $second = Location::create(['kode' => '2-03-02', 'chamber' => '2', 'baris' => '03', 'kolom' => 2, 'kapasitas' => 2, 'status' => 'normal']);
        $third = Location::create(['kode' => '2-04-01', 'chamber' => '2', 'baris' => '04', 'kolom' => 1, 'kapasitas' => 2, 'status' => 'normal']);
        $page = Livewire::test(InboundWork::class)->fillForm(['customer_id' => $this->customer->id, 'product_id' => $this->product->id])
            ->call('suggestDestination')->assertSet('destinationRoom', '1')->assertSet('destinationRow', '01')
            ->assertSee('inbound-inline-location')->assertSee('inbound-label-preview')->assertDontSee('<inbound-location-picker', false)
            ->set('destinationRoom', '2')->assertSet('destinationRow', '03')->assertSet('data.planned_location_id', $second->id)
            ->set('destinationRow', '04')->assertSet('data.planned_location_id', $third->id)
            ->set('destinationRow', '99')->assertSet('data.planned_location_id', null)
            ->call('suggestDestination')->assertSet('data.planned_location_id', $this->destination->id);
        $page->call('browseDestinationRoom', '2')->assertSet('destinationRoom', '2')
            ->assertSet('destinationRow', null)->assertSet('data.planned_location_id', null)
            ->assertSee('inbound-location-grid')->assertSee('Belum dipilih')
            ->call('chooseLocation', $third->id)->assertSet('data.planned_location_id', $third->id)->assertSet('destinationRow', '04')
            ->call('browseDestinationRoom', '2')->assertSet('data.planned_location_id', $third->id)
            ->call('browseDestinationRoom', '999')->assertHasErrors(['data.planned_location_id'])
            ->assertSet('data.planned_location_id', $third->id)
            ->call('chooseLocation', $second->id)->assertHasNoErrors(['data.planned_location_id'])
            ->assertSet('data.planned_location_id', $second->id);
        $this->assertDatabaseCount('cages', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_block_browser_clears_destination_and_keeps_selection_and_draft_in_sync(): void
    {
        Location::create(['chamber' => '5', 'block' => 'A', 'lane' => 20, 'depth' => 1, 'kapasitas' => 4]);
        $rear = Location::create(['chamber' => '5', 'block' => 'A', 'lane' => 20, 'depth' => 2, 'kapasitas' => 4]);
        $other = Location::create(['chamber' => '5', 'block' => 'B', 'lane' => 1, 'depth' => 1, 'kapasitas' => 4]);
        Location::create(['chamber' => '6', 'block' => 'C', 'lane' => 1, 'depth' => 1, 'kapasitas' => 4]);
        $page = Livewire::test(InboundWork::class)->fillForm($this->data())
            ->call('chooseLocation', $rear->id)->assertHasNoErrors(['data.planned_location_id'])->assertSet('destinationGroup', 'block-A')
            ->assertSee('5-A40')->assertSee('Depan')->assertSee('Belakang')
            ->assertDontSee('Ubah lokasi tujuan')
            ->call('browseDestinationGroup', 'block-B')->assertSet('destinationGroup', 'block-B')
            ->assertSet('data.planned_location_id', null)->assertSee('Belum dipilih')->assertSee('Tidak ada petak')
            ->call('chooseLocation', $other->id)
            ->call('browseDestinationGroup', 'block-B')->assertSet('data.planned_location_id', $other->id)
            ->call('browseDestinationGroup', 'block-C')->assertHasErrors(['data.planned_location_id'])
            ->assertSet('data.planned_location_id', $other->id)->assertSet('destinationGroup', 'block-B');
        Livewire::test(InboundWork::class)->assertSet('destinationGroup', 'block-B')
            ->assertSet('destinationRoom', '5')->assertSet('data.planned_location_id', $other->id);
        $page->call('browseDestinationRoom', '6')->assertSet('destinationGroup', null)
            ->assertSet('data.planned_location_id', null)->assertSee('6-C01')->assertDontSee('5-B01')
            ->call('browseDestinationGroup', 'block-A')->assertHasErrors(['data.planned_location_id'])
            ->assertSet('data.planned_location_id', null)
            ->call('suggestDestination')->assertHasNoErrors(['data.planned_location_id']);
        $location = Location::findOrFail($page->get('data.planned_location_id'));
        $page->assertSet('destinationGroup', 'block-'.$location->block)
            ->assertSet('destinationRoom', $location->chamber);
        $this->assertDatabaseCount('cages', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_location_selectors_skip_pending_reservations_and_reject_blocked_cells(): void
    {
        Setting::current()->update(['max_stack_height' => 1]);
        app(InboundIntakeService::class)->store(null, $this->data(), $this->supervisor, (string) Str::uuid());
        $blocked = Location::create(['kode' => '1-01-02', 'chamber' => '1', 'baris' => '01', 'kolom' => 2, 'kapasitas' => 2, 'status' => 'blocked']);
        $free = Location::create(['kode' => '1-01-03', 'chamber' => '1', 'baris' => '01', 'kolom' => 3, 'kapasitas' => 2, 'status' => 'normal']);
        Livewire::test(InboundWork::class)->set('destinationRoom', '1')->assertSet('data.planned_location_id', $free->id)
            ->call('chooseLocation', $this->destination->id)->assertHasErrors(['data.planned_location_id'])
            ->call('chooseLocation', $blocked->id)->assertHasErrors(['data.planned_location_id']);
        $this->assertDatabaseCount('cages', 1);
    }

    public function test_restored_draft_keeps_location_selectors_in_sync(): void
    {
        $other = Location::create(['kode' => '2-05-03', 'chamber' => '2', 'baris' => '05', 'kolom' => 3, 'kapasitas' => 2, 'status' => 'normal']);
        Livewire::test(InboundWork::class)->call('chooseLocation', $other->id);
        Livewire::test(InboundWork::class)->assertSet('destinationRoom', '2')->assertSet('destinationRow', '05')->assertSet('data.planned_location_id', $other->id);
    }

    public function test_restored_front_draft_switches_to_a_newly_available_rear_cell_before_printing(): void
    {
        $front = Location::create(['chamber' => '1', 'block' => 'A', 'lane' => 1, 'depth' => 1]);
        Livewire::test(InboundWork::class)->fillForm($this->data())
            ->call('chooseLocation', $front->id)->assertHasNoFormErrors();

        $rear = Location::create(['chamber' => '1', 'block' => 'A', 'lane' => 1, 'depth' => 2]);
        $page = Livewire::test(InboundWork::class)->assertSet('data.planned_location_id', $rear->id)
            ->assertSee('Isi petak belakang terlebih dahulu')->assertNotDispatched('inbound-label-requested');
        $this->assertSame($rear->kode, $page->instance()->labelPreview['location']);
        $this->assertDatabaseCount('cages', 0);
    }

    public function test_preview_uses_real_asset_owner_product_tare_and_planned_location(): void
    {
        $page = Livewire::test(InboundWork::class)->fillForm($this->data());
        $preview = $page->instance()->labelPreview;
        $this->assertSame('W-0001', $preview['cage']);
        $this->assertSame($this->customer->nama, $preview['customer']);
        $this->assertStringContainsString($this->product->kode, $preview['product']);
        $this->assertSame(20.0, $preview['tare']);
        $this->assertSame($this->destination->kode, $preview['location']);
        $this->assertNull($preview['barcode']);
        $page->assertSee('Barcode nomor penerimaan dibuat saat disimpan');
        $this->assertDatabaseCount('receipt_number_allocations', 0);
        $this->assertDatabaseCount('cages', 0);
    }

    public function test_new_floor_destination_is_preferred_and_reaches_label_and_forklift(): void
    {
        $front = Location::create(['chamber' => '1', 'block' => 'B', 'lane' => 1, 'depth' => 1, 'kapasitas' => 2]);
        $rear = Location::create(['chamber' => '1', 'block' => 'B', 'lane' => 1, 'depth' => 2, 'kapasitas' => 2]);
        $page = Livewire::test(InboundWork::class)->fillForm($this->data())
            ->call('suggestDestination')->assertSet('destinationFormat', 'new')
            ->assertSet('data.planned_location_id', $rear->id)
            ->assertSee('Blok B')->assertSee('Lajur')->assertSee('Depan')->assertSee('Belakang')
            ->assertSeeHtml('aria-label="1-B01, Isi petak belakang terlebih dahulu"')->assertSee('1-B02')
            ->call('chooseLocation', $front->id)->assertHasErrors(['data.planned_location_id'])
            ->assertSet('data.planned_location_id', $rear->id);
        $this->assertSame('1-B02', $page->instance()->labelPreview['location']);
        $page->call('browseDestinationFormat', 'legacy')->assertSet('data.planned_location_id', null)
            ->call('chooseLocation', $this->destination->id)->assertSet('destinationFormat', 'legacy');
        $page->call('browseDestinationFormat', 'new')->assertSet('data.planned_location_id', null)
            ->call('chooseLocation', $rear->id)->call('save')->assertHasNoFormErrors();
        $cage = Cage::sole();
        $this->assertSame($rear->id, $cage->planned_location_id);
        $this->assertSame('1-B02', $cage->planned_location_code);
        $this->assertNull($cage->location_id);
        $this->get(route('inbound-cages.label', $cage))->assertOk()->assertSee('1-B02');
        $this->actingAs(User::factory()->forkliftDriver()->create());
        Livewire::test(Putaway::class)->call('scan', $cage->barcode)
            ->assertSet('scannedLocationId', $rear->id)->call('savePutaway')->assertSet('status', 'success');
        $this->assertSame($rear->id, $cage->fresh()->location_id);
        $this->assertSame(0, $front->occupyingCages()->count());
    }

    public function test_new_rack_levels_in_same_column_remain_separate_and_check_weight(): void
    {
        config(['app.rack_storage_enabled' => true]);
        $lower = Location::create(['chamber' => '3', 'location_type' => 'rack', 'rack_code' => 'A',
            'rack_column' => 1, 'rack_level' => 1, 'kapasitas' => 1, 'max_weight_kg' => 500, 'status' => 'normal']);
        $upper = Location::create(['chamber' => '3', 'location_type' => 'rack', 'rack_code' => 'A',
            'rack_column' => 1, 'rack_level' => 2, 'kapasitas' => 1, 'max_weight_kg' => 200, 'status' => 'normal']);
        $page = Livewire::test(InboundWork::class)->fillForm($this->data())
            ->call('browseDestinationFormat', 'new')->call('browseDestinationRoom', '3')
            ->assertSee('Rak A')->assertSee('Level')->assertSee('3-A01-1')->assertSee('3-A01-2')
            ->call('chooseLocation', $upper->id)->assertHasErrors(['data.planned_location_id'])
            ->assertSet('data.planned_location_id', null)
            ->call('chooseLocation', $lower->id)->assertHasNoErrors(['data.planned_location_id']);
        $this->assertSame('3-A01-1', $page->instance()->labelPreview['location']);
        $page->set('data.gross_kg', 120)->call('chooseLocation', $upper->id)
            ->assertHasNoErrors(['data.planned_location_id'])->assertSet('data.planned_location_id', $upper->id);
        $this->assertSame('3-A01-2', $page->instance()->labelPreview['location']);
        $this->assertDatabaseCount('cages', 0);
    }

    public function test_lane_picker_accepts_seven_days_and_disables_both_cells_at_eight_days(): void
    {
        $front = Location::create(['chamber' => '1', 'block' => 'A', 'lane' => 1, 'depth' => 1, 'kapasitas' => 4]);
        $rear = Location::create(['chamber' => '1', 'block' => 'A', 'lane' => 1, 'depth' => 2, 'kapasitas' => 4]);
        $alternative = Location::create(['chamber' => '1', 'block' => 'A', 'lane' => 2, 'depth' => 1, 'kapasitas' => 4]);
        $this->freezeTime();
        app(InboundIntakeService::class)->store(null, $this->data(extra: ['planned_location_id' => $rear->id]), $this->supervisor, (string) Str::uuid());
        $this->travel(7)->days();
        // Filament's browser selects submit strings for the customer and SKU.
        $page = Livewire::test(InboundWork::class)->fillForm($this->data('W-0002', [
            'customer_id' => (string) $this->customer->id,
            'product_id' => (string) $this->product->id,
        ]))->call('suggestDestination')->assertSet('data.planned_location_id', $rear->id)
            ->call('chooseLocation', $rear->id)->assertHasNoFormErrors()->assertSet('data.planned_location_id', $rear->id)
            ->assertSeeHtml('aria-label="1-A02, Tersedia, Sisa 7 slot cage"');

        $this->travel(1)->day();
        $page->call('suggestDestination')->assertSet('data.planned_location_id', $alternative->id);
        foreach ([$front, $rear] as $cell) {
            $this->assertSame('incompatible', collect($page->instance()->locationData)->firstWhere('id', $cell->id)['tone']);
            $page->assertSeeHtml('aria-label="'.$cell->kode.', Lajur tidak sesuai pelanggan, SKU, atau rentang FIFO 7 hari"')
                ->call('chooseLocation', $cell->id)->assertHasErrors(['data.planned_location_id'])
                ->assertSet('data.planned_location_id', $alternative->id);
        }
    }

    public function test_save_rolls_back_intake_after_an_incompatible_cage_moves_to_the_selected_lane(): void
    {
        $front = Location::create(['chamber' => '1', 'block' => 'A', 'lane' => 1, 'depth' => 1, 'kapasitas' => 4]);
        $alternative = Location::create(['chamber' => '1', 'block' => 'A', 'lane' => 2, 'depth' => 1]);
        $this->freezeTime();
        $original = app(InboundIntakeService::class)->store(null, $this->data(), $this->supervisor, (string) Str::uuid());
        $floors = app(FloorLocationService::class);
        $stored = $floors->place($original->id, $this->destination->id, $this->supervisor);
        $this->travel(8)->days();
        $page = Livewire::test(InboundWork::class)->fillForm($this->data('W-0002'))
            ->call('chooseLocation', $front->id)->assertHasNoFormErrors()->assertSet('data.planned_location_id', $front->id);
        $rear = Location::create(['chamber' => '1', 'block' => 'A', 'lane' => 1, 'depth' => 2, 'kapasitas' => 4]);
        $floors->move($stored, $rear, $this->supervisor, 'Pemindahan cage lama');

        $page->call('save')->assertHasErrors(['data.planned_location_id'])->assertSet('orderId', null)
            ->assertSet('data.planned_location_id', $alternative->id)->assertSee('Selisih 8 hari')
            ->assertSee('Periksa tujuan baru '.$alternative->kode)->assertNotDispatched('inbound-label-requested');
        $this->assertDatabaseCount('inbound_orders', 1);
        $this->assertDatabaseCount('cages', 1);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertSame($rear->id, $original->fresh()->location_id);
        $page->call('save')->assertHasNoFormErrors()->assertDispatched('inbound-label-requested');
        $this->assertSame($alternative->kode, Cage::findOrFail($page->get('lastCageId'))->planned_location_code);
    }

    public function test_restoring_an_inbound_draft_rechecks_the_lane_when_its_fifo_span_reaches_eight_days(): void
    {
        $this->freezeTime();
        $this->destination->update(['status' => 'blocked']);
        $old = Location::create(['chamber' => '1', 'block' => 'A', 'lane' => 1, 'depth' => 1]);
        $next = Location::create(['chamber' => '1', 'block' => 'A', 'lane' => 2, 'depth' => 1]);
        app(InboundIntakeService::class)->store(null, $this->data(extra: ['planned_location_id' => $old->id]), $this->supervisor, (string) Str::uuid());
        $this->travel(7)->days();
        Livewire::test(InboundWork::class)->fillForm($this->data('W-0002'))
            ->call('suggestDestination')->assertSet('data.planned_location_id', $old->id);

        $this->travel(1)->day();
        $restored = Livewire::test(InboundWork::class)->assertSet('data.planned_location_id', $next->id)
            ->assertSee('Periksa tujuan baru '.$next->kode);
        $this->assertSame($next->kode, $restored->instance()->labelPreview['location']);
        $this->assertDatabaseCount('cages', 1);

        // The second lane can also become unavailable while the draft is open.
        $reservation = app(InboundIntakeService::class)->store(null, $this->data('W-0003', ['planned_location_id' => $next->id]), $this->supervisor, (string) Str::uuid());
        $this->travel(8)->days();
        $restored->call('save')->assertHasErrors(['data.planned_location_id'])
            ->assertSet('data.planned_location_id', null)->assertSee('Belum ada lajur yang tersedia')
            ->assertNotDispatched('inbound-label-requested');
        $this->assertSame($next->id, $reservation->fresh()->planned_location_id);
        $this->assertDatabaseCount('cages', 2);
        $this->assertDatabaseCount('stock_movements', 2);
    }

    public function test_next_fifo_group_skips_a_lane_blocked_by_an_offline_front_reservation(): void
    {
        $this->freezeTime();
        $layout = ['chamber' => '1', 'block' => 'A'];
        Location::create($layout + ['lane' => 1, 'depth' => 1]);
        $oldRear = Location::create($layout + ['lane' => 1, 'depth' => 2]);
        $claimedFront = Location::create($layout + ['lane' => 2, 'depth' => 1]);
        Location::create($layout + ['lane' => 3, 'depth' => 1]);
        $newRear = Location::create($layout + ['lane' => 3, 'depth' => 2]);
        $intake = app(InboundIntakeService::class);
        $old = $intake->store(null, $this->data(extra: ['planned_location_id' => $oldRear->id]), $this->supervisor, (string) Str::uuid());
        app(FloorLocationService::class)->place($old->id, $oldRear->id, $this->supervisor);
        $this->travel(8)->days();
        $reserved = $intake->store(null, $this->data('W-0002', ['planned_location_id' => $claimedFront->id]), $this->supervisor, (string) Str::uuid());
        $reserved->update(['putaway_device_id' => (string) Str::uuid(), 'putaway_claim_token' => (string) Str::uuid()]);
        $blockedRear = Location::create($layout + ['lane' => 2, 'depth' => 2]);

        $page = Livewire::test(InboundWork::class)->fillForm($this->data('W-0003'))
            ->call('suggestDestination')->assertSet('data.planned_location_id', $newRear->id)
            ->call('save')->assertHasNoFormErrors();
        $incoming = Cage::findOrFail($page->get('lastCageId'));
        $this->assertSame($newRear->kode, $incoming->planned_location_code);
        $this->assertSame($oldRear->id, $old->fresh()->location_id);
        $this->assertSame($claimedFront->id, $reserved->fresh()->planned_location_id);

        // A previously planned, unclaimed putaway must also skip the inaccessible rear.
        $incoming->update(['planned_location_id' => $blockedRear->id, 'planned_location_code' => $blockedRear->kode]);
        $this->assertSame($newRear->id, app(LocationSuggestionService::class)->forPutaway($incoming)->id);
    }

    public function test_new_back_position_is_rejected_when_front_is_occupied(): void
    {
        $front = Location::create(['chamber' => '1', 'block' => 'B', 'lane' => 1, 'depth' => 1, 'kapasitas' => 2]);
        $cage = app(InboundIntakeService::class)->store(null, $this->data(extra: ['planned_location_id' => $front->id]), $this->supervisor, (string) Str::uuid());
        app(FloorLocationService::class)->place($cage->id, $front->id, $this->supervisor);
        $rear = Location::create(['chamber' => '1', 'block' => 'B', 'lane' => 1, 'depth' => 2, 'kapasitas' => 2]);
        Livewire::test(InboundWork::class)->fillForm($this->data('W-0002', ['planned_location_id' => null]))
            ->call('chooseLocation', $rear->id)->assertHasErrors(['data.planned_location_id'])
            ->assertSet('data.planned_location_id', null);
        $this->assertSame(1, Cage::count());
    }

    public function test_front_offline_placement_closes_both_cells_in_the_inbound_picker(): void
    {
        $front = Location::create(['chamber' => '1', 'block' => 'A', 'lane' => 1, 'depth' => 1]);
        $cage = app(InboundIntakeService::class)->store(null, $this->data(extra: ['planned_location_id' => $front->id]), $this->supervisor, (string) Str::uuid());
        $cage->update(['putaway_device_id' => (string) Str::uuid(), 'putaway_claim_token' => (string) Str::uuid()]);
        $back = Location::create(['chamber' => '1', 'block' => 'A', 'lane' => 1, 'depth' => 2]);
        $page = Livewire::test(InboundWork::class)->fillForm($this->data('W-0002'));
        $cells = collect($page->instance()->locationData)->keyBy('id');

        $this->assertSame('offline-claim', $cells[$front->id]['tone']);
        $this->assertSame('access-blocked', $cells[$back->id]['tone']);
    }

    public function test_legacy_draft_is_preserved_and_legacy_suggestion_remains_a_fallback(): void
    {
        Livewire::test(InboundWork::class)->fillForm($this->data())->call('suggestDestination')
            ->assertSet('data.planned_location_id', $this->destination->id)->assertSet('destinationFormat', 'legacy');
        $new = Location::create(['chamber' => '1', 'block' => 'B', 'lane' => 1, 'depth' => 1, 'kapasitas' => 2, 'status' => 'blocked']);
        Livewire::test(InboundWork::class)->assertSet('data.planned_location_id', $this->destination->id)
            ->assertSet('destinationFormat', 'legacy')->call('suggestDestination')
            ->assertSet('data.planned_location_id', $this->destination->id);
        $new->update(['status' => 'normal']);
        Livewire::test(InboundWork::class)->assertSet('data.planned_location_id', $this->destination->id)
            ->assertSet('destinationFormat', 'legacy')->call('suggestDestination')
            ->assertSet('data.planned_location_id', $new->id)->assertSet('destinationFormat', 'new');
    }

    public function test_save_creates_order_cage_and_destination_without_claiming_physical_placement(): void
    {
        $data = $this->data();
        $token = (string) Str::uuid();
        $service = app(InboundIntakeService::class);
        $cage = $service->store(null, $data, $this->supervisor, $token);
        $this->assertSame($cage->id, $service->store(null, $data, $this->supervisor, $token)->id);
        $this->assertSame(1, InboundOrder::count());
        $this->assertSame(1, Cage::count());
        $this->assertSame(1, StockMovement::where('tipe', 'IN')->count());
        $this->assertSame($this->destination->id, $cage->planned_location_id);
        $this->assertSame('1-01-01', $cage->planned_location_code);
        $this->assertNull($cage->location_id);
        $this->assertSame(CageStatus::PENDING, $cage->status);
        $this->assertSame(0, $this->destination->occupyingCages()->count());
        $this->assertSame(1, $this->destination->pendingInboundCages()->count());
        $this->assertNull($cage->jumlah_dus_awal);
        $this->assertSame('300.00', $cage->net_kg);
    }

    public function test_handling_agreement_defaults_from_customer_and_override_survives_next_cage_and_reload(): void
    {
        $this->customer->update(['handling_billing_timing' => 'on_exit']);
        $page = Livewire::test(InboundWork::class)->set('data.customer_id', $this->customer->id)
            ->assertSet('data.handling_billing_timing', 'on_exit');
        $data = $this->data('BM-WORK', ['handling_billing_timing' => 'first_invoice']);
        $page->fillForm($data)->call('save')->assertHasNoFormErrors();
        $order = InboundOrder::sole();
        $this->assertSame('first_invoice', $order->handling_billing_timing);
        $page->assertSet('data.handling_billing_timing', 'first_invoice');
        $page->fillForm($this->data('BM-WORK2'))->call('save')->assertHasNoFormErrors();
        $this->assertSame(2, $order->cages()->count());
        $this->assertSame('first_invoice', $order->fresh()->handling_billing_timing);
        Livewire::withQueryParams(['order' => $order->id])->test(InboundWork::class)
            ->assertSet('data.handling_billing_timing', 'first_invoice');
    }

    public function test_reused_token_with_changed_payload_is_rejected(): void
    {
        $data = $this->data();
        $token = (string) Str::uuid();
        app(InboundIntakeService::class)->store(null, $data, $this->supervisor, $token);
        try {
            app(InboundIntakeService::class)->store(null, array_merge($data, ['gross_kg' => 400]), $this->supervisor, $token);
            $this->fail('Changed replay accepted');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('cage_asset_kode', $error->errors());
        }
        $this->assertSame(1, Cage::count());
    }

    public function test_destination_reservation_prevents_overbooking_and_failed_save_rolls_back_order(): void
    {
        Setting::current()->update(['max_stack_height' => 1]);
        app(InboundIntakeService::class)->store(null, $this->data(), $this->supervisor, (string) Str::uuid());
        $this->assertFalse($this->destination->fresh()->canReceive());
        $this->assertCount(0, app(LocationSuggestionService::class)->availableLocations());
        try {
            app(InboundIntakeService::class)->store(null, $this->data('W-0002'), $this->supervisor, (string) Str::uuid());
            $this->fail('Reserved slot was overbooked');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('planned_location_id', $error->errors());
        }
        $this->assertSame(1, InboundOrder::count());
        $this->assertSame(1, Cage::count());
    }

    public function test_one_screen_repeats_cages_in_same_order_and_retains_customer_product(): void
    {
        $page = Livewire::test(InboundWork::class)->fillForm($this->data(extra: ['gross_kg' => 320.75, 'jumlah_dus' => 5]))->call('save')
            ->assertHasNoFormErrors()->assertSet('data.customer_id', $this->customer->id)
            ->assertSet('data.product_id', $this->product->id)->assertSet('data.cage_asset_kode', null);
        $page->assertDispatched('inbound-label-requested',
            componentId: $page->instance()->getId(),
            url: route('inbound-cages.label', $page->get('lastCageId')),
            nextCage: ['code' => 'W-0001', 'sku' => 'SKU-WORK', 'lot' => 'LOT-WORK', 'quantity' => '300.75 kg', 'product' => 'Ikan Curah'],
        );
        $orderId = $page->get('orderId');
        $page->fillForm($this->data('W-0002'))->call('save')->assertHasNoFormErrors()->assertSet('orderId', $orderId);
        $this->assertSame(1, InboundOrder::count());
        $this->assertSame(2, Cage::count());
        $this->assertSame(0, $this->destination->occupyingCages()->count());
    }

    public function test_continue_same_goods_copies_saved_values_and_keeps_cartons_editable_per_cage(): void
    {
        $this->product->update(['uom' => 'dus']);
        $defaultRate = PricingType::create(['nama' => 'Bulanan', 'unit' => 'Month', 'billing_basis' => 'period_based', 'qty_basis' => 'flat']);
        $chosenRate = PricingType::create(['nama' => 'Harian', 'unit' => 'Day', 'billing_basis' => 'per_event_per_day', 'qty_basis' => 'net_kg']);
        foreach ([$defaultRate, $chosenRate] as $type) {
            RateCard::create(['customer_id' => $this->customer->id, 'pricing_type_id' => $type->id, 'tarif' => 1000]);
        }
        $this->customer->update(['default_pricing_type_id' => $defaultRate->id]);
        $expiry = today()->subDay()->toDateString();
        $page = Livewire::test(InboundWork::class)->fillForm($this->data(extra: [
            'lot_no' => null, 'customer_delivery_note_no' => 'SJ-12', 'expiry_date' => $expiry,
            'stock_status' => 'Normal', 'jumlah_dus' => 12, 'pricing_type_id' => $chosenRate->id,
        ]))->call('save')->assertHasNoFormErrors();
        $firstId = $page->get('lastCageId');
        $page->call('continueSameGoods', $firstId)
            ->assertNotDispatched('inbound-label-requested')
            ->assertSet('data.customer_id', $this->customer->id)->assertSet('data.product_id', $this->product->id)
            ->assertSet('data.lot_no', 'SJ-12')->assertSet('data.expiry_date', $expiry)
            ->assertSet('data.jumlah_dus', 12)->assertSet('data.stock_status', 'Hold')
            ->assertSet('data.pricing_type_id', $chosenRate->id);
        $this->assertDatabaseCount('cages', 1);
        $this->assertDatabaseCount('stock_movements', 1);

        $secondAsset = CageAsset::create(['kode' => 'W-0002', 'barcode' => 'W-0002', 'pallet_type_id' => $this->pallet->id]);
        $page->call('scanCage', $secondAsset->barcode)
            ->set('data.jumlah_dus', 8)->set('data.gross_kg', 220)->set('data.tare_kg', 20)
            ->call('save')->assertHasNoFormErrors();
        $secondId = $page->get('lastCageId');
        $page->call('continueSameGoods', $secondId)->assertSet('data.jumlah_dus', 8)
            ->assertNotDispatched('inbound-label-requested');
        $this->assertDatabaseHas('cages', ['id' => $firstId, 'jumlah_dus_awal' => 12, 'net_kg' => 300]);
        $this->assertDatabaseHas('cages', ['id' => $secondId, 'jumlah_dus_awal' => 8, 'net_kg' => 200]);
        $this->assertDatabaseCount('inbound_orders', 1);
        $this->assertDatabaseCount('cages', 2);
        $this->assertDatabaseCount('stock_movements', 2);
    }

    public function test_continue_same_goods_keeps_optional_fields_empty_for_a_kg_sku(): void
    {
        $page = Livewire::test(InboundWork::class)->fillForm($this->data())->call('save')->assertHasNoFormErrors();
        $page->call('continueSameGoods', $page->get('lastCageId'))->assertSet('data.lot_no', 'LOT-WORK');
        $this->assertNull($page->get('data.jumlah_dus'));
        $this->assertNull($page->get('data.expiry_date'));
    }

    public function test_different_goods_clears_goods_and_weighing_but_keeps_the_truck_and_saved_stock(): void
    {
        $nextProduct = Product::create(['customer_id' => $this->customer->id, 'kode' => 'SKU-NEXT', 'deskripsi' => 'Barang lain', 'uom' => 'kg']);
        $nextCage = $this->data('W-0002');
        Location::create(['kode' => '1-02-01', 'chamber' => '1', 'baris' => '02', 'kolom' => 1, 'kapasitas' => 2]);
        $order = InboundOrder::create([
            'customer_id' => $this->customer->id, 'tanggal' => today(), 'status' => 'draft',
            'supplier' => 'Pemasok QA', 'truck_plate' => 'B 9123 XY', 'container_no' => 'MNBU3649018',
            'customer_delivery_note_no' => 'SJ-QA', 'asn_no' => 'ASN-QA', 'plugin_jam' => 2.5, 'overtime_jam' => 1,
            'handling_billing_timing' => 'on_exit', 'storage_plans' => [
                ['product_id' => $nextProduct->id, 'expected_cages' => 3, 'storage_type' => 'auto'],
            ],
        ]);
        $page = Livewire::withQueryParams(['order' => $order->id])->test(InboundWork::class)
            ->fillForm($this->data(extra: ['jumlah_dus' => 8, 'expiry_date' => today()->addDay()->toDateString(), 'stock_status' => 'Hold']))
            ->call('save')->assertHasNoFormErrors();
        $savedId = $page->get('lastCageId');
        $transport = $order->fresh()->only(['customer_id', 'supplier', 'truck_plate', 'container_no', 'customer_delivery_note_no',
            'asn_no', 'plugin_jam', 'overtime_jam', 'handling_billing_timing', 'storage_plans']);
        $page->call('scanCage', $nextCage['cage_asset_kode'])->set('data.gross_kg', 241)
            ->set('data', array_replace($page->get('data'), [
                'tare_kg' => 23, 'tare_alasan' => 'Tare lama', 'weight_variance_reason' => 'Selisih barang lama',
                'lot_no' => 'LOT-LAMA', 'expiry_date' => today()->toDateString(), 'jumlah_dus' => 8,
                'stock_status' => 'Hold', 'untagged_pallet' => true, 'untagged_pallet_type_id' => $this->pallet->id,
                'untagged_owner' => 'customer',
            ]))
            ->call('startDifferentGoods', $savedId + 1)->assertReturned(false)->assertSet('data.gross_kg', 241)
            ->call('startDifferentGoods', $savedId)->assertReturned(true)->assertSet('orderId', $order->id)
            ->assertSet('lastCageId', $savedId)->assertSet('acceptedCageCode', null)->assertSet('scanError', null)
            ->assertSet('suggestedLocationId', null)->assertSet('destinationRoom', null)->assertSet('destinationRow', null)
            ->assertSet('destinationGroup', null)->assertSet('data.stock_status', 'Normal')->assertSet('data.untagged_pallet', false)
            ->assertSet('data.untagged_owner', 'kent')->assertDispatched('inbound-scan-reset')->assertNotDispatched('inbound-label-requested');
        foreach (['product_id', 'cage_asset_kode', 'gross_kg', 'tare_kg', 'tare_alasan', 'weight_variance_reason', 'lot_no',
            'expiry_date', 'jumlah_dus', 'planned_location_id', 'untagged_pallet_type_id'] as $field) {
            $page->assertSet('data.'.$field, null);
        }
        $this->assertNull($page->instance()->labelPreview['product']);
        $this->assertNull($page->instance()->labelPreview['location']);
        $restored = Livewire::withQueryParams([])->test(InboundWork::class)->assertSet('orderId', $order->id)
            ->assertSet('data.product_id', null)->assertSet('data.gross_kg', null)->assertSet('data.planned_location_id', null);
        foreach ($transport as $field => $value) {
            $this->assertEquals($value, $field === 'storage_plans' ? array_values($restored->get('data.'.$field)) : $restored->get('data.'.$field));
        }
        $this->assertDatabaseCount('inbound_orders', 1);
        $this->assertDatabaseCount('cages', 1);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertEquals($transport, $order->fresh()->only(array_keys($transport)));
        $page->set('data.product_id', $nextProduct->id)->assertDispatched('inbound-focus-cage', componentId: $page->instance()->getId());
        $this->assertNotNull($page->get('data.planned_location_id'));
        $page->call('scanCage', $nextCage['cage_asset_kode'])->set('data.gross_kg', 130)->set('data.tare_kg', 20)
            ->call('startDifferentGoods', $savedId)->assertReturned(true)
            ->call('continueSameGoods', $savedId)->assertReturned(false)
            ->assertSet('data.product_id', $nextProduct->id)->assertSet('data.gross_kg', 130)
            ->assertSet('acceptedCageCode', $nextCage['cage_asset_kode'])->call('save')->assertHasNoFormErrors();
        $this->assertDatabaseHas('cages', ['inbound_id' => $order->id, 'product_id' => $nextProduct->id, 'net_kg' => 110]);
        $this->assertDatabaseCount('stock_movements', 2);
        $secondId = $page->get('lastCageId');
        $page->call('continueSameGoods', $secondId)->assertReturned(true)
            ->call('startDifferentGoods', $secondId)->assertReturned(false)->assertSet('data.product_id', $nextProduct->id);
    }

    public static function differentGoodsRateOptions(): array
    {
        return ['explicit default' => [true, true], 'single storage rate' => [false, false], 'several without default' => [true, false]];
    }

    #[DataProvider('differentGoodsRateOptions')]
    public function test_different_goods_resets_rate_to_customer_default_or_only_storage_rate(bool $multiple, bool $hasDefault): void
    {
        $rate = PricingType::create(['nama' => 'Bulanan', 'unit' => 'Month', 'billing_basis' => 'period_based', 'qty_basis' => 'flat']);
        RateCard::create(['customer_id' => $this->customer->id, 'pricing_type_id' => $rate->id, 'tarif' => 1200]);
        $used = $rate;
        if ($multiple) {
            $used = PricingType::create(['nama' => 'Harian', 'unit' => 'Day', 'billing_basis' => 'per_event_per_day', 'qty_basis' => 'net_kg']);
            RateCard::create(['customer_id' => $this->customer->id, 'pricing_type_id' => $used->id, 'tarif' => 200]);
        }
        if ($hasDefault) {
            $this->customer->update(['default_pricing_type_id' => $rate->id]);
        }
        $page = Livewire::test(InboundWork::class)->fillForm($this->data(extra: ['pricing_type_id' => $used->id]))
            ->call('save')->assertHasNoFormErrors()->assertSet('data.pricing_type_id', $used->id);
        $page->call('startDifferentGoods', $page->get('lastCageId'))->assertReturned(true)
            ->assertSet('data.pricing_type_id', $multiple && ! $hasDefault ? null : $rate->id);
        $this->assertDatabaseHas('cages', ['id' => $page->get('lastCageId'), 'pricing_type_id' => $used->id]);
    }

    public function test_quick_add_customer_preserves_draft_and_selects_created_customer(): void
    {
        $page = Livewire::test(InboundWork::class)->set('data.gross_kg', 320)
            ->callFormComponentAction('customer_id', 'createOption', data: ['search' => 'Boga Baru', 'nama' => 'PT Boga Baru', 'kode' => null])
            ->assertHasNoFormErrors()->assertSet('data.gross_kg', 320);
        $created = Customer::where('nama', 'PT Boga Baru')->firstOrFail();
        $page->assertSet('data.customer_id', $created->id);
        $this->assertStringStartsWith('CUS-', $created->kode);
    }

    public function test_customer_popup_reuses_storage_options_per_request_and_refreshes_them_between_requests(): void
    {
        $first = PricingType::create(['nama' => 'Storage Modal A', 'unit' => 'Month', 'billing_basis' => 'period_based', 'qty_basis' => 'cage']);
        $second = PricingType::create(['nama' => 'Storage Modal B', 'unit' => 'Month', 'billing_basis' => 'period_based', 'qty_basis' => 'cage']);
        $other = Customer::create(['kode' => 'OTHER-MODAL', 'nama' => 'PT Pelanggan Modal Lain']);
        foreach ([[$this->customer, $first], [$other, $second]] as [$customer, $type]) {
            RateCard::create(['customer_id' => $customer->id, 'pricing_type_id' => $type->id, 'tarif' => 1000]);
        }
        $page = Livewire::test(InboundWork::class)->set('data.customer_id', $this->customer->id);
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $page->mountFormComponentAction('customer_id', 'createOption')->assertSee('Tambah Pelanggan');
            $storageQueries = collect(DB::getQueryLog())->filter(fn ($query) => str_contains($query['query'], 'pricing_types') && str_contains($query['query'], 'billing_basis'));
            $this->assertLessThanOrEqual(2, $storageQueries->count(), 'Opening a small modal must not rebuild storage queries dozens of times.');
        } finally {
            DB::disableQueryLog();
        }
        $page->unmountFormComponentAction();
        $options = fn () => collect($page->instance()->form->getFlatComponents())
            ->first(fn ($field) => $field instanceof Select && $field->getName() === 'pricing_type_id')->getOptions();
        $this->assertSame([$first->id => 'Storage Modal A'], $options());
        $first->update(['nama' => 'Storage Modal A Terbaru']);
        $page->call('$refresh');
        $this->assertSame([$first->id => 'Storage Modal A Terbaru'], $options());
        $page->set('data.customer_id', $other->id);
        $this->assertSame([$second->id => 'Storage Modal B'], $options());
        $this->assertDatabaseCount('inbound_orders', 0);
        $this->assertDatabaseCount('cages', 0);
    }

    public function test_quick_add_sku_uses_selected_owner_and_preserves_draft(): void
    {
        $page = Livewire::test(InboundWork::class)->fillForm(['customer_id' => $this->customer->id])->set('data.gross_kg', 320)
            ->callFormComponentAction('product_id', 'createOption', data: ['search' => 'IKAN-BARU', 'kode' => 'IKAN-BARU', 'deskripsi' => 'Ikan Segar', 'uom' => 'kg'])
            ->assertHasNoFormErrors()->assertSet('data.gross_kg', 320);
        $product = Product::where('kode', 'IKAN-BARU')->firstOrFail();
        $this->assertSame($this->customer->id, $product->customer_id);
        $this->assertNull($product->berat_per_dus);
        $page->assertSet('data.product_id', $product->id);
    }

    public function test_duplicate_quick_add_displays_field_error_and_preserves_draft(): void
    {
        Livewire::test(InboundWork::class)->set('data.gross_kg', 320)
            ->callFormComponentAction('customer_id', 'createOption', data: ['search' => 'PT. Penerimaan', 'nama' => 'PT. Penerimaan Terpadu'])
            ->assertHasFormComponentActionErrors(['nama'])->assertSet('data.gross_kg', 320);
        $this->assertSame(1, Customer::count());
    }

    public function test_work_preserves_order_services_and_restores_next_cage_draft(): void
    {
        $data = $this->data(extra: ['plugin_jam' => 2.5, 'overtime_jam' => 1.25, 'supplier' => 'Supplier Kerja']);
        Livewire::test(InboundWork::class)->fillForm($data)->call('save')->assertHasNoFormErrors();
        $order = InboundOrder::sole();
        $this->assertSame('2.50', $order->plugin_jam);
        $this->assertSame('1.25', $order->overtime_jam);
        $this->assertSame('Supplier Kerja', $order->supplier);
        Livewire::test(InboundWork::class)->assertSet('orderId', $order->id)
            ->assertSet('data.customer_id', $this->customer->id)->assertSet('data.plugin_jam', 2.5)
            ->assertSet('data.cage_asset_kode', null);
    }

    public function test_invalid_intake_stays_on_work_page_without_empty_order(): void
    {
        Livewire::test(InboundWork::class)->fillForm($this->data(extra: ['gross_kg' => 10]))
            ->call('save')->assertHasFormErrors(['tare_kg'])->assertSet('orderId', null);
        $this->assertSame(0, InboundOrder::count());
        $this->assertSame(0, Cage::count());
    }

    public function test_carton_count_is_required_for_carton_skus_on_the_work_page_and_when_saving_directly(): void
    {
        $this->product->update(['uom' => 'dus']);
        $data = $this->data();
        unset($data['jumlah_dus']);
        try {
            app(InboundIntakeService::class)->store(null, $data, $this->supervisor, (string) Str::uuid());
            $this->fail('Penerimaan SKU dus tanpa jumlah berhasil disimpan.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('jumlah_dus', $error->errors());
        }
        $page = Livewire::test(InboundWork::class)->fillForm($data)
            ->call('save')->assertHasFormErrors(['jumlah_dus' => 'required'])
            ->assertSet('data.cage_asset_kode', 'W-0001');
        foreach ([0, 1.5] as $invalid) {
            $page->set('data.jumlah_dus', $invalid)->call('save')->assertHasFormErrors(['jumlah_dus']);
        }
        $this->assertDatabaseCount('inbound_orders', 0);
        $this->assertDatabaseCount('cages', 0);
        $this->assertDatabaseCount('stock_movements', 0);
        $page->assertNotDispatched('inbound-label-requested')
            ->set('data.jumlah_dus', 12)->call('save')->assertHasNoFormErrors()
            ->assertDispatched('inbound-label-requested', nextCage: [
                'code' => 'W-0001', 'sku' => 'SKU-WORK', 'lot' => 'LOT-WORK', 'quantity' => '12 dus', 'product' => 'Ikan Curah',
            ]);
        $cage = Cage::sole();
        $this->assertEquals(12, $cage->jumlah_dus_awal);
        $this->assertEquals(12, $cage->jumlah_dus_sisa);
        $this->assertEquals(12, $cage->stockMovements()->sole()->dus);
    }

    public function test_regular_admin_cannot_bypass_quick_add_method(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        Livewire::test(InboundWork::class)->call('createCustomer', ['search' => 'Nama Baru', 'nama' => 'PT Baru'])->assertForbidden();
        $this->assertSame(1, Customer::count());
    }

    public function test_search_is_required_before_quick_add(): void
    {
        Livewire::test(InboundWork::class)
            ->callFormComponentAction('customer_id', 'createOption', data: ['search' => '', 'nama' => 'PT Belum Dicari'])
            ->assertHasFormComponentActionErrors(['search' => 'required']);
        $this->assertSame(1, Customer::count());
    }

    public function test_driver_confirms_label_destination_with_one_scan_and_ok(): void
    {
        Setting::current()->update(['max_stack_height' => 1]);
        $cage = app(InboundIntakeService::class)->store(null, $this->data(), $this->supervisor, (string) Str::uuid());
        $this->actingAs(User::factory()->forkliftDriver()->create());
        Livewire::test(Putaway::class)->call('scan', $cage->barcode)->assertSet('step', 'confirm')
            ->assertSet('scannedLocationId', $this->destination->id)->assertSee('OK')->call('savePutaway')->assertSet('status', 'success');
        $this->assertSame(CageStatus::STORED, $cage->fresh()->status);
        $this->assertSame($this->destination->id, $cage->fresh()->location_id);
        $this->assertSame(1, $cage->fresh()->stack_position);
        $this->assertSame(0, $this->destination->pendingInboundCages()->count());
    }

    public function test_different_actual_location_requires_reason_and_releases_planned_capacity(): void
    {
        $cage = app(InboundIntakeService::class)->store(null, $this->data(), $this->supervisor, (string) Str::uuid());
        $actual = Location::create(['kode' => '2-01-01', 'chamber' => '2', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 2, 'status' => 'normal']);
        try {
            app(FloorLocationService::class)->place($cage->id, $actual->id, $this->supervisor);
            $this->fail('Changed placement without reason accepted');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('reason', $error->errors());
        }
        $placed = app(FloorLocationService::class)->place($cage->id, $actual->id, $this->supervisor, 'Lokasi berbeda di lapangan');
        $this->assertSame($actual->id, $placed->location_id);
        $this->assertSame('1-01-01', $placed->planned_location_code);
        $this->assertSame(0, $this->destination->committedCageCount());
    }

    public function test_label_contains_destination_permanent_barcode_and_initial_weight_after_partial(): void
    {
        $cage = app(InboundIntakeService::class)->store(null, $this->data(), $this->supervisor, (string) Str::uuid());
        $cage->update(['net_kg' => 100, 'gross_kg' => 120]);
        $url = route('inbound-cages.label', $cage);
        $this->get($url)->assertOk()->assertSee('1-01-01')->assertSee('W-0001')->assertSee('100.00 kg')->assertSee('Tanpa dus');
        $this->get($url.'?download=1')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get($url.'?preview=1')->assertOk()->assertSee('preview-width')->assertSee('100.00 kg');
        $this->assertSame(1, Cage::count());
        $this->assertSame(1, StockMovement::count());
        $this->actingAs(User::factory()->forkliftDriver()->create());
        $this->get($url)->assertForbidden();
        $this->get($url.'?preview=1')->assertForbidden();
    }

    public function test_blocked_label_destination_requires_actual_selection_and_reason_on_pda(): void
    {
        $cage = app(InboundIntakeService::class)->store(null, $this->data(), $this->supervisor, (string) Str::uuid());
        $actual = Location::create(['kode' => '2-01-01', 'chamber' => '2', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 2, 'status' => 'normal']);
        $this->destination->update(['status' => 'blocked']);
        $this->actingAs(User::factory()->forkliftDriver()->create());
        $page = Livewire::test(Putaway::class)->call('scan', $cage->barcode)->assertSet('step', 'location')
            ->call('pickLocation', $actual->id)->assertSet('step', 'confirm')
            ->call('savePutaway')->assertSet('status', 'error');
        $this->assertSame(CageStatus::PENDING, $cage->fresh()->status);
        $page->set('reason', 'lokasi_penuh')->call('savePutaway')->assertSet('status', 'success');
        $this->assertSame($actual->id, $cage->fresh()->location_id);
        $page->call('scan', $cage->barcode)->assertSet('status', 'error');
        $this->assertSame(1, ActivityLog::where('aksi', 'putaway.scan')->count());
    }

    public function test_reprint_from_existing_cage_drawer_retains_inbound_destination(): void
    {
        $cage = app(InboundIntakeService::class)->store(null, $this->data(), $this->supervisor, (string) Str::uuid());
        Livewire::test(ListCages::class)->set('activeTab', 'all')
            ->mountTableAction('cetakLabel', $cage)->assertSee('1-01-01')->assertSee('LOKASI TUJUAN')
            ->assertSee(route('inbound-cages.label', ['cage' => $cage, 'download' => 1]), false);
        $this->assertSame(1, StockMovement::count());
    }

    public function test_operators_cannot_open_admin_work_page(): void
    {
        foreach (['forklift_driver', 'gate_security'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->get(InboundWork::getUrl())->assertForbidden();
        }
    }
}
