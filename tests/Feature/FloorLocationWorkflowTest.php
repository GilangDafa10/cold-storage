<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\MoveCage;
use App\Filament\Pages\Pengaturan;
use App\Filament\Pages\RoomMap;
use App\Filament\Pages\ScanPutaway;
use App\Filament\Resources\LocationResource\Pages\EditLocation;
use App\Models\ActivityLog;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\CageLocationMovement;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\FloorLocationService;
use App\Services\LocationBatchGenerator;
use App\Services\PartialPickService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class FloorLocationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function cage(string $code): Cage
    {
        $customer = Customer::firstOrCreate(['kode' => 'QA'], ['nama' => 'Uji Lantai']);
        $product = Product::firstOrCreate(['customer_id' => $customer->id, 'kode' => 'SKU'], ['deskripsi' => 'Uji', 'uom' => 'dus']);
        $pallet = PalletType::firstOrCreate(['nama' => 'Uji'], ['tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => $code, 'barcode' => $code, 'pallet_type_id' => $pallet->id]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);

        return Cage::create(['cage_asset_id' => $asset->id, 'customer_id' => $customer->id, 'product_id' => $product->id, 'inbound_id' => $order->id, 'pallet_type_id' => $pallet->id, 'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100, 'lot_no' => 'QA', 'status' => CageStatus::PENDING, 'stock_status' => 'Normal', 'tgl_masuk' => today()]);
    }

    private function location(int $column, int $capacity = 3): Location
    {
        return Location::create(['kode' => Location::composeKode('4K', 3, $column), 'chamber' => '4K', 'baris' => '03', 'kolom' => $column, 'kapasitas' => $capacity, 'status' => 'normal']);
    }

    public function test_block_generation_is_idempotent_and_never_uses_manual_levels(): void
    {
        $g = app(LocationBatchGenerator::class);
        $this->assertSame(6, $g->generateBlock('4', 'A', 1, 6)['created']);
        $this->assertSame(6, $g->generateBlock('4', 'A', 1, 6)['skipped']);
        $this->assertDatabaseHas('locations', ['kode' => '4-A06', 'block' => 'A', 'lane' => 3, 'depth' => 2, 'level' => null]);
        $this->assertSame(6, Location::count());
    }

    public function test_supervisor_changes_height_for_all_floor_cells_from_settings(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $first = $this->location(1, 10);
        $second = $this->location(2, 3);
        $rack = Location::create(['chamber' => '4', 'rack_code' => 'R', 'rack_column' => 1,
            'rack_level' => 1, 'max_weight_kg' => 500, 'status' => 'normal']);
        $page = Livewire::test(Pengaturan::class)->assertFormSet(['max_stack_height' => 8]);
        foreach ([8, 10, 6] as $height) {
            $page->fillForm(['max_stack_height' => $height])->call('save')->assertHasNoFormErrors();
            $this->assertSame($height, Setting::maxStackHeight());
            $this->assertSame($height, $first->fresh()->kapasitas);
            $this->assertSame($height, $second->fresh()->kapasitas);
            $this->assertSame(1, $rack->fresh()->kapasitas);
        }
        foreach ([0, -1, 2.5, null] as $invalid) {
            $page->fillForm(['max_stack_height' => $invalid])->call('save')->assertHasFormErrors(['max_stack_height']);
            $this->assertSame(6, Setting::maxStackHeight());
        }
        Livewire::test(EditLocation::class, ['record' => $first->id])->call('save')->assertHasNoFormErrors();
        $first->update(['kapasitas' => 10]);
        $this->assertSame(6, $first->fresh()->kapasitas);

        $page->fillForm(['max_stack_height' => 7]);
        $this->actingAs(User::factory()->admin()->create());
        $page->call('save')->assertForbidden();
        $this->assertSame(6, Setting::maxStackHeight());
    }

    public function test_setting_cannot_go_below_physical_stack_height_plus_pending_reservation(): void
    {
        $this->actingAs($user = User::factory()->supervisor()->create());
        $location = $this->location(1);
        $top = $this->cage('QA-STACK-TOP');
        app(FloorLocationService::class)->place($top->id, $location->id, $user);
        $top->update(['stack_position' => 3]);
        $this->cage('QA-STACK-RESERVED')->update(['planned_location_id' => $location->id]);
        $page = Livewire::test(Pengaturan::class);
        $page->fillForm(['max_stack_height' => 3])->call('save')->assertHasFormErrors(['max_stack_height']);
        $this->assertSame(8, Setting::maxStackHeight());
        $this->assertSame(8, $location->fresh()->kapasitas);
        $page->fillForm(['max_stack_height' => 4])->call('save')->assertHasNoFormErrors();
        $this->assertSame(4, $location->fresh()->kapasitas);
        $this->assertFalse(Location::whereKey($location->id)->hasRoom()->exists());
        $this->assertSame(1, $location->occupyingCages()->count());
    }

    public function test_default_eight_cage_capacity_rejects_ninth_putaway_and_move(): void
    {
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);
        $location = $this->location(1, 12);
        $source = $this->location(2, 10);
        $service = app(FloorLocationService::class);
        foreach (range(1, 8) as $i) {
            $service->place($this->cage('QA-FULL-'.$i)->id, $location->id, $user);
        }
        $pending = $this->cage('QA-NINTH');
        try {
            $service->place($pending->id, $location->id, $user);
            $this->fail('Ninth cage must not fit');
        } catch (\RuntimeException $e) {
            $this->assertSame('location-full', $e->getMessage());
        }
        $service->place($pending->id, $source->id, $user);
        try {
            $service->move($pending->fresh(), $location, $user, 'Uji tujuan penuh');
            $this->fail('Move into full location must be rejected');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('destinationId', $e->errors());
        }
        $this->assertSame(8, $location->occupyingCages()->count());
        $this->assertSame($source->id, $pending->fresh()->location_id);
        $this->assertSame(8, $location->occupyingCages()->max('stack_position'));
    }

    public function test_putaway_assigns_levels_and_move_preserves_stock_and_identity(): void
    {
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);
        $from = $this->location(1);
        $to = $this->location(2);
        $a = $this->cage('QA-A');
        $b = $this->cage('QA-B');
        $service = app(FloorLocationService::class);
        $service->place($a->id, $from->id, $user);
        $service->place($b->id, $from->id, $user);
        $this->assertSame(1, $a->fresh()->stack_position);
        $this->assertSame(2, $b->fresh()->stack_position);
        $date = $b->tgl_masuk->toDateString();
        $net = $b->net_kg;
        $asset = $b->cage_asset_id;
        $movement = $service->move($b->fresh(), $to, $user, 'Merapikan jalur pengambilan');
        $this->assertSame($to->id, $b->fresh()->location_id);
        $this->assertSame(1, $b->fresh()->stack_position);
        $this->assertSame($date, $b->fresh()->tgl_masuk->toDateString());
        $this->assertSame($net, $b->fresh()->net_kg);
        $this->assertSame($asset, $b->fresh()->cage_asset_id);
        $this->assertSame(0, StockMovement::count());
        $this->assertSame($from->id, $movement->from_location_id);
        $this->assertSame(2, $movement->from_position);
        $this->assertDatabaseHas('activity_logs', ['aksi' => 'location.move', 'record_id' => $movement->id, 'user_id' => $user->id]);
    }

    public function test_cage_below_another_cage_cannot_be_moved(): void
    {
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);
        $from = $this->location(1);
        $to = $this->location(2);
        $service = app(FloorLocationService::class);
        $a = $this->cage('QA-A');
        $b = $this->cage('QA-B');
        $service->place($a->id, $from->id, $user);
        $service->place($b->id, $from->id, $user);
        try {
            $service->move($a->fresh(), $to, $user, 'Pindah lokasi uji');
            $this->fail('Bottom cage must be blocked');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('cageId', $e->errors());
        }
        $this->assertSame(0, CageLocationMovement::count());
        $this->assertSame($from->id, $a->fresh()->location_id);
    }

    public function test_move_search_rejects_lower_cage_and_clears_previous_selection(): void
    {
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);
        $from = $this->location(1);
        $to = $this->location(2);
        $lower = $this->cage('QA-LOWER');
        $upper = $this->cage('QA-UPPER');
        $service = app(FloorLocationService::class);
        $service->place($lower->id, $from->id, $user);
        $service->place($upper->id, $from->id, $user);

        Livewire::test(MoveCage::class)
            ->set('barcode', 'QA-UPPER')->call('findCage')
            ->assertHasNoErrors()->assertSet('cageId', $upper->id)
            ->assertSeeHtml('id="move-destination"')
            ->set('destinationId', $to->id)
            ->set('barcode', 'QA-LOWER')->call('findCage')
            ->assertHasErrors(['barcode'])
            ->assertSee('Cage masih tertutup QA-UPPER.')
            ->assertSet('cageId', null)->assertSet('sourceLocationId', null)
            ->assertSet('destinationId', null)
            ->assertSeeHtml('id="move-destination"')
            ->set('barcode', 'QA-UPPER')->call('findCage')
            ->assertHasNoErrors()->assertSet('cageId', $upper->id)
            ->assertSeeHtml('id="move-destination"');

        $this->assertSame($from->id, $lower->fresh()->location_id);
        $this->assertSame(0, CageLocationMovement::count());
    }

    public function test_destination_choices_follow_room_and_row_and_clear_dependent_selections(): void
    {
        $this->actingAs($user = User::factory()->supervisor()->create());
        $from = $this->location(1);
        $to = $this->location(2);
        $secondRow = Location::create(['kode' => '4K-04-01', 'chamber' => '4K', 'baris' => '04', 'kolom' => 1, 'kapasitas' => 12]);
        $otherRoom = Location::create(['kode' => '5-01-01', 'chamber' => '5', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 12]);
        $cage = $this->cage('QA-CASCADE');
        app(FloorLocationService::class)->place($cage->id, $from->id, $user);
        $page = Livewire::test(MoveCage::class)->set('barcode', 'QA-CASCADE')->call('findCage');
        $this->assertCount(0, $page->get('destinationColumns'));
        $this->assertFalse($page->get('destinations')->contains('id', $from->id));
        $page->set('destinationRoom', '4K');
        $this->assertSame(['03', '04'], $page->get('destinationRows'));
        $page->set('destinationRow', '03');
        $this->assertSame([$to->id], $page->get('destinationColumns')->pluck('id')->all());
        $page->set('destinationId', $to->id)->set('destinationRow', '04')->assertSet('destinationId', null);
        $this->assertSame([$secondRow->id], $page->get('destinationColumns')->pluck('id')->all());
        $page->set('destinationId', $secondRow->id)->set('destinationRoom', '5')
            ->assertSet('destinationRow', null)->assertSet('destinationId', null);
        $page->set('destinationRow', '01');
        $this->assertSame([$otherRoom->id], $page->get('destinationColumns')->pluck('id')->all());
        $this->assertSame($from->id, $cage->fresh()->location_id);
        $this->assertDatabaseCount('cage_location_movements', 0);
    }

    public function test_move_rejects_destination_from_another_room_then_saves_valid_cascade(): void
    {
        $this->actingAs($user = User::factory()->supervisor()->create());
        $from = $this->location(1);
        $to = $this->location(2);
        $otherRoom = Location::create(['kode' => '5-01-01', 'chamber' => '5', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 12]);
        $cage = $this->cage('QA-CASCADE');
        app(FloorLocationService::class)->place($cage->id, $from->id, $user);
        $page = Livewire::test(MoveCage::class)->set('barcode', 'QA-CASCADE')->call('findCage')
            ->set('destinationRoom', '4K')->set('destinationRow', '03')->set('destinationId', $otherRoom->id)
            ->set('reason', 'Pindah lokasi pengujian')->call('move')->assertHasErrors(['destinationId']);
        $this->assertSame($from->id, $cage->fresh()->location_id);
        $this->assertDatabaseCount('cage_location_movements', 0);
        $page->set('destinationId', $to->id)->call('move')->assertHasNoErrors()
            ->assertSet('destinationRoom', null)->assertSet('destinationRow', null)->assertSet('destinationId', null);
        $this->assertSame($to->id, $cage->fresh()->location_id);
        $this->assertDatabaseHas('cage_location_movements', ['cage_id' => $cage->id, 'from_location_id' => $from->id, 'to_location_id' => $to->id]);
    }

    public function test_unavailable_destinations_are_hidden_and_stale_blocked_selection_cannot_save(): void
    {
        $this->actingAs($user = User::factory()->supervisor()->create());
        Setting::current()->update(['max_stack_height' => 1]);
        $from = $this->location(1);
        $to = $this->location(2);
        $full = $this->location(3, 1);
        $blocked = $this->location(4);
        $blocked->update(['status' => 'blocked']);
        $cage = $this->cage('QA-CASCADE');
        $service = app(FloorLocationService::class);
        $service->place($cage->id, $from->id, $user);
        $service->place($this->cage('QA-FULL')->id, $full->id, $user);
        $page = Livewire::test(MoveCage::class)->set('barcode', 'QA-CASCADE')->call('findCage')
            ->set('destinationRoom', '4K')->set('destinationRow', '03');
        $this->assertSame([$to->id], $page->get('destinationColumns')->pluck('id')->all());
        $page->set('destinationId', $to->id)->set('reason', 'Pindah lokasi pengujian');
        $to->update(['status' => 'blocked']);
        $page->call('move')->assertHasErrors(['destinationId']);
        $this->assertSame($from->id, $cage->fresh()->location_id);
        $this->assertDatabaseCount('cage_location_movements', 0);
    }

    public function test_reserved_cage_cannot_move(): void
    {
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);
        $from = $this->location(1);
        $to = $this->location(2);
        $cage = $this->cage('QA-A');
        $service = app(FloorLocationService::class);
        $service->place($cage->id, $from->id, $user);
        $order = OutboundOrder::create(['customer_id' => $cage->customer_id, 'tanggal' => today()]);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $cage->product_id, 'qty_diminta' => 1, 'uom' => 'dus']);
        Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 1]);
        $this->expectException(ValidationException::class);
        $service->move($cage->fresh(), $to, $user, 'Pindah lokasi uji');
    }

    public function test_move_workspace_is_visible_before_lookup_and_tile_guards_include_reservations(): void
    {
        $this->actingAs($user = User::factory()->supervisor()->create());
        Setting::current()->update(['max_stack_height' => 1]);
        $from = $this->location(1);
        $to = $this->location(2);
        $reserved = $this->location(3, 1);
        $blocked = $this->location(4);
        $blocked->update(['status' => 'blocked']);
        $pending = $this->cage('QA-RESERVED');
        $pending->update(['planned_location_id' => $reserved->id]);
        $cage = $this->cage('QA-TILES');
        app(FloorLocationService::class)->place($cage->id, $from->id, $user);

        $page = Livewire::test(MoveCage::class)
            ->assertSeeInOrder(['Pilih cage', 'Pilih tujuan', 'Alasan perpindahan', 'Konfirmasi'])
            ->assertSeeHtml('data-testid="move-step-one"')->assertSeeHtml('data-testid="move-step-two"')
            ->assertSeeHtml('data-testid="move-step-three"')->assertSee('Belum ada cage dipilih.')
            ->set('barcode', 'QA-TILES')->call('findCage');
        foreach ([$from, $reserved, $blocked] as $unavailable) {
            $page->call('chooseDestination', $unavailable->id)->assertHasErrors(['destinationId'])->assertSet('destinationId', null);
        }
        $page->call('chooseDestination', $to->id)->assertHasNoErrors()
            ->assertSet('destinationRoom', '4K')->assertSet('destinationRow', '03')->assertSet('destinationId', $to->id)
            ->call('chooseDestinationRoom', 'MISSING')->assertHasErrors(['destinationRoom'])->assertSet('destinationId', $to->id)
            ->call('chooseDestinationRoom', '4K')->assertSet('destinationId', $to->id);
        $this->assertSame($from->id, $cage->fresh()->location_id);
        $this->assertDatabaseCount('cage_location_movements', 0);
    }

    public function test_tile_move_uses_actual_next_stack_level_and_preserves_stock_identity(): void
    {
        $this->actingAs($user = User::factory()->admin()->create());
        $from = $this->location(1);
        $to = $this->location(2, 12);
        $other = Location::create(['kode' => '5-01-01', 'chamber' => '5', 'baris' => '01', 'kolom' => 1, 'kapasitas' => null]);
        $service = app(FloorLocationService::class);
        $top = $this->cage('QA-DEST-TOP');
        $service->place($top->id, $to->id, $user);
        $top->update(['stack_position' => 5]);
        $cage = $this->cage('QA-TILE-SAVE');
        $service->place($cage->id, $from->id, $user);
        $before = $cage->fresh()->only(['cage_asset_id', 'tgl_masuk', 'net_kg', 'jumlah_dus_sisa', 'status']);
        Livewire::test(MoveCage::class)->set('barcode', 'QA-TILE-SAVE')->call('findCage')
            ->call('chooseDestination', $to->id)->assertSee('Level 6')
            ->call('chooseDestinationRoom', '5')->assertSet('destinationId', null)->assertSet('destinationRow', null)
            ->call('chooseDestination', $other->id)->assertSee('Sisa 8 slot')
            ->call('chooseDestination', $to->id)->set('reason', 'Penataan ulang')
            ->call('move')->assertHasNoErrors()->assertSet('resolvedBarcode', null)->assertSet('cageId', null);
        $this->assertSame($to->id, $cage->fresh()->location_id);
        $this->assertSame(6, $cage->fresh()->stack_position);
        $this->assertEquals($before, $cage->fresh()->only(array_keys($before)));
        $this->assertDatabaseHas('cage_location_movements', ['cage_id' => $cage->id, 'from_position' => 1, 'to_position' => 6, 'reason' => 'Penataan ulang']);
    }

    public function test_changing_barcode_invalidates_lookup_and_cannot_move_the_previous_cage(): void
    {
        $this->actingAs($user = User::factory()->admin()->create());
        $from = $this->location(1);
        $to = $this->location(2);
        $cage = $this->cage('QA-STALE-LOOKUP');
        app(FloorLocationService::class)->place($cage->id, $from->id, $user);
        Livewire::test(MoveCage::class)->set('barcode', 'QA-STALE-LOOKUP')->call('findCage')
            ->call('chooseDestination', $to->id)->set('reason', 'Penataan ulang')
            ->set('barcode', 'OTHER')->assertSet('cageId', null)->assertSet('resolvedBarcode', null)
            ->assertSet('destinationId', null)->call('move')->assertHasErrors(['barcode']);
        $this->assertSame($from->id, $cage->fresh()->location_id);
        $this->assertDatabaseCount('cage_location_movements', 0);
    }

    public function test_move_prefix_suggestions_match_literal_start_and_preserve_movement_guards(): void
    {
        $this->actingAs($user = User::factory()->admin()->create());
        $service = app(FloorLocationService::class);
        $from = $this->location(1);
        $lower = $this->cage('D-0101');
        $top = $this->cage('D-0102');
        $other = $this->cage('D-0200');
        $allocated = $this->cage('D-0300');
        $service->place($lower->id, $from->id, $user);
        $service->place($top->id, $from->id, $user);
        $service->place($other->id, $this->location(2)->id, $user);
        $service->place($allocated->id, $this->location(3)->id, $user);
        $service->place($this->cage('A-0100')->id, $this->location(4)->id, $user);
        $this->cage('D-0900');
        $this->cage('D-9999')->update(['status' => CageStatus::OUT]);
        $order = OutboundOrder::create(['customer_id' => $allocated->customer_id, 'tanggal' => today()]);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $allocated->product_id, 'qty_diminta' => 1, 'uom' => 'dus']);
        Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $allocated->id, 'dus_rencana' => 1]);

        $page = Livewire::test(MoveCage::class);
        $this->assertSame([], $page->get('cageSuggestions'));
        $page->set('barcode', 'D');
        $suggestions = collect($page->get('cageSuggestions'))->keyBy('code');
        $this->assertSame(['D-0101', 'D-0102', 'D-0200', 'D-0300'], $suggestions->keys()->all());
        $this->assertFalse($suggestions['D-0101']['selectable']);
        $this->assertSame('Tertutup D-0102', $suggestions['D-0101']['unavailable_reason']);
        $this->assertTrue($suggestions['D-0102']['selectable']);
        $this->assertFalse($suggestions['D-0300']['selectable']);
        $page->call('selectSuggestedCage', $lower->id)->assertHasErrors(['barcode'])->assertSet('cageId', null)
            ->call('selectSuggestedCage', $allocated->id)->assertHasErrors(['barcode'])->assertSet('cageId', null)
            ->set('barcode', 'd-01');
        $this->assertSame(['D-0101', 'D-0102'], array_column($page->get('cageSuggestions'), 'code'));
        $page->set('barcode', '01');
        $this->assertSame([], $page->get('cageSuggestions'));
        $page->set('barcode', 'D%');
        $this->assertSame([], $page->get('cageSuggestions'));
        $page->set('barcode', 'D-01')->call('selectSuggestedCage', $other->id)->assertHasErrors(['barcode'])->assertSet('cageId', null)
            ->set('barcode', 'D-02')->call('selectSuggestedCage', $other->id)->assertHasNoErrors()
            ->assertSet('barcode', 'D-0200')->assertSet('resolvedBarcode', 'D-0200')->assertSet('cageId', $other->id);
        $this->assertSame([], $page->get('cageSuggestions'));
        $this->assertDatabaseCount('cage_location_movements', 0);
    }

    public function test_move_suggestions_load_later_cages_without_requiring_a_narrower_query(): void
    {
        $this->actingAs($user = User::factory()->supervisor()->create());
        $cages = [];
        for ($i = 1; $i <= 24; $i++) {
            $cages[$i] = $this->cage(sprintf('D-%04d', $i));
            app(FloorLocationService::class)->place($cages[$i]->id, $this->location(10 + $i)->id, $user);
        }
        $page = Livewire::test(MoveCage::class)->set('barcode', 'D');
        $this->assertCount(21, $page->get('cageSuggestions'));
        $page->assertSeeHtml('data-suggestion-code="D-0020"')->assertDontSeeHtml('data-suggestion-code="D-0021"')
            ->call('selectSuggestedCage', $cages[21]->id)->assertHasErrors(['barcode'])->assertSet('cageId', null)
            ->call('loadMoreCageSuggestions', 'OLD-QUERY')->assertSet('suggestionLimit', 20)
            ->call('loadMoreCageSuggestions', 'D')->assertSet('suggestionLimit', 40);
        $this->assertCount(24, $page->get('cageSuggestions'));
        $page->assertSeeHtml('data-suggestion-code="D-0024"')
            ->call('selectSuggestedCage', $cages[24]->id)->assertHasNoErrors()->assertSet('cageId', $cages[24]->id)
            ->assertSet('suggestionLimit', 20)->set('barcode', 'D-0004')->assertSet('suggestionLimit', 20)
            ->call('selectSuggestedCage', $cages[4]->id)->assertHasNoErrors()->assertSet('cageId', $cages[4]->id);
        $this->assertDatabaseCount('cage_location_movements', 0);
    }

    public function test_full_blocked_and_unmapped_destinations_reject_move(): void
    {
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);
        Setting::current()->update(['max_stack_height' => 1]);
        $from = $this->location(1);
        $to = $this->location(2, 1);
        $service = app(FloorLocationService::class);
        $a = $this->cage('QA-A');
        $b = $this->cage('QA-B');
        $service->place($a->id, $from->id, $user);
        $service->place($b->id, $to->id, $user);
        foreach ([[], ['kapasitas' => 3, 'status' => 'blocked'], ['status' => 'normal', 'kolom' => null]] as $change) {
            $to->update($change);
            try {
                $service->move($a->fresh(), $to, $user, 'Pindah lokasi uji');
                $this->fail('Destination should be rejected');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('destinationId', $e->errors());
            }
        }
        $this->assertSame(0, CageLocationMovement::count());
    }

    public function test_mapping_is_explicit_and_legacy_barcode_still_works(): void
    {
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);
        $old = Location::create(['kode' => 'OLD-L3', 'chamber' => '4K', 'level' => '3', 'kapasitas' => 3, 'status' => 'normal']);
        $this->assertNull($old->kolom);
        app(FloorLocationService::class)->map($old, '4', 3, 5, $user);
        $this->assertSame('OLD-L3', $old->fresh()->legacy_kode);
        $this->assertSame('4-03-05', $old->fresh()->kode);
        $cage = $this->cage('QA-A');
        Livewire::test(ScanPutaway::class)->call('scan', 'QA-A')->call('scan', 'OLD-L3');
        // A different physical location requires the existing override reason flow.
        if ($cage->fresh()->status === CageStatus::PENDING) {
            Livewire::test(ScanPutaway::class)->call('scan', 'QA-A')->call('scan', 'OLD-L3')->set('reason', 'lokasi_penuh')->call('savePutaway');
        }
        $this->assertSame($old->id, $cage->fresh()->location_id);
        $this->assertSame(1, $cage->fresh()->stack_position);
    }

    public function test_map_and_movement_are_accessible_to_forklift_but_not_gate_role(): void
    {
        $this->actingAs(User::factory()->forkliftDriver()->create());
        $this->location(1);
        Livewire::test(RoomMap::class)->assertSee('4K-03-01');
        Livewire::test(MoveCage::class)->assertSee('Scan / ketik nomor cage');
        $this->actingAs(User::factory()->gateSecurity()->create());
        $this->get(RoomMap::getUrl())->assertForbidden();
        $this->get(MoveCage::getUrl())->assertForbidden();
    }

    public function test_picked_cage_frees_floor_position_while_awaiting_gate_out(): void
    {
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);
        $from = $this->location(1, 2);
        $service = app(FloorLocationService::class);
        $a = $this->cage('QA-A');
        $b = $this->cage('QA-B');
        $c = $this->cage('QA-C');
        $service->place($a->id, $from->id, $user);
        $service->place($b->id, $from->id, $user);
        $b->update(['status' => CageStatus::PICKED, 'jumlah_dus_sisa' => 0]);
        $this->assertSame(1, $from->occupyingCages()->count());
        $this->assertFalse($from->isFull(null));
        $service->place($c->id, $from->id, $user);
        $this->assertSame(2, $c->fresh()->stack_position);
        $this->assertNull($b->fresh()->tgl_keluar);
    }

    public function test_pick_rechecks_floor_stack_after_allocation(): void
    {
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);
        $location = $this->location(1);
        $service = app(FloorLocationService::class);
        $a = $this->cage('QA-A');
        $b = $this->cage('QA-B');
        $service->place($a->id, $location->id, $user);
        $order = OutboundOrder::create(['customer_id' => $a->customer_id, 'tanggal' => today()]);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $a->product_id, 'qty_diminta' => 10, 'uom' => 'dus']);
        $pick = Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $a->id, 'dus_rencana' => 10]);
        $service->place($b->id, $location->id, $user);
        try {
            app(PartialPickService::class)->execute($pick, 10, null, $user);
            $this->fail('Buried cage must not be picked');
        } catch (\RuntimeException $e) {
            $this->assertSame('stock-inaccessible', $e->getMessage());
        }
        $this->assertNull($pick->fresh()->picked_at);
        $this->assertSame(10, $a->fresh()->jumlah_dus_sisa);
    }

    public function test_room_map_exposes_actual_coordinates_levels_and_capacity_without_guessing_legacy_positions(): void
    {
        $user = User::factory()->forkliftDriver()->create();
        $this->actingAs($user);
        $location = $this->location(5, 4);
        $legacy = Location::create(['kode' => 'OLD-L1', 'chamber' => 'A', 'status' => 'normal']);
        $cage = $this->cage('MAP-A');
        app(FloorLocationService::class)->place($cage->id, $location->id, $user);

        $page = Livewire::test(RoomMap::class);
        $data = $page->instance()->mapData;
        $mapped = collect($data)->firstWhere('id', $location->id);
        $this->assertSame([1], $mapped['levels']);
        $this->assertSame([['id' => $cage->id, 'level' => 1, 'code' => 'MAP-A', 'customer' => 'Uji Lantai', 'sku' => 'SKU', 'type' => 'Uji', 'shape' => 'neutral']], $mapped['cages']);
        $this->assertSame(3, $mapped['row']);
        $this->assertSame(5, $mapped['column']);
        $this->assertSame(1, $mapped['count']);
        $this->assertSame(8, $mapped['capacity']);
        $this->assertSame('occupied', $mapped['tone']);
        $this->assertSame(0, collect($data)->firstWhere('id', $legacy->id)['column']);
        $this->assertArrayNotHasKey('price', $mapped);
        $page->call('showLocation', $location->id)->assertSet('selectedLocationId', $location->id);
        $page->call('showLocation', $legacy->id)->assertSet('selectedLocationId', $legacy->id);
    }

    public function test_room_map_uses_each_physical_assets_type_for_its_actual_level(): void
    {
        $user = User::factory()->forkliftDriver()->create();
        $this->actingAs($user);
        $location = $this->location(1);
        $expected = [];
        foreach (['Pallet Kayu Standar' => 'wood', 'Pallet Plastik Food Grade' => 'plastic', 'Cage Besi' => 'metal'] as $name => $shape) {
            $cage = $this->cage('TYPE-'.Cage::count());
            $type = PalletType::create(['nama' => $name, 'tare_kg' => 20]);
            // The asset is authoritative, even if the stock cycle has an older type.
            $cage->cageAsset->update(['pallet_type_id' => $type->id]);
            app(FloorLocationService::class)->place($cage->id, $location->id, $user);
            $expected[] = ['id' => $cage->id, 'level' => count($expected) + 1, 'code' => $cage->cageAsset->kode, 'customer' => 'Uji Lantai', 'sku' => 'SKU', 'type' => $name, 'shape' => $shape];
        }
        $data = Livewire::test(RoomMap::class)->instance()->mapData;
        $actual = collect(collect($data)->firstWhere('id', $location->id)['cages'])->sortBy('level')->values()->all();
        $this->assertSame($expected, $actual);
        $this->assertSame('neutral', (new PalletType(['nama' => 'Tipe tanpa keterangan']))->mapShape());
    }

    public function test_room_map_opens_only_the_clicked_cage_and_can_return_to_location_details(): void
    {
        $user = User::factory()->forkliftDriver()->create();
        $this->actingAs($user);
        $location = $this->location(1);
        $a = $this->cage('CLICK-BOTTOM');
        $b = $this->cage('CLICK-TOP');
        app(FloorLocationService::class)->place($a->id, $location->id, $user);
        app(FloorLocationService::class)->place($b->id, $location->id, $user);
        Livewire::test(RoomMap::class)->call('showCage', $location->id, $a->id)
            ->assertSet('selectedCageId', $a->id)->assertSee('CLICK-BOTTOM')->assertDontSeeHtml('<strong>CLICK-TOP</strong>')
            ->assertDispatched('open-modal', id: 'room-location-detail')
            ->call('showCage', $location->id, $b->id)->assertSet('selectedCageId', $b->id)
            ->assertSee('CLICK-TOP')->assertDontSeeHtml('<strong>CLICK-BOTTOM</strong>')
            ->call('showLocation', $location->id)->assertSet('selectedCageId', null)
            ->assertSee('CLICK-BOTTOM')->assertSee('CLICK-TOP');
    }

    public function test_room_map_rejects_stale_or_unrelated_cage_selection(): void
    {
        $user = User::factory()->forkliftDriver()->create();
        $this->actingAs($user);
        $from = $this->location(1);
        $to = $this->location(2);
        $cage = $this->cage('CLICK-MOVED');
        app(FloorLocationService::class)->place($cage->id, $from->id, $user);
        app(FloorLocationService::class)->move($cage->fresh(), $to, $user, 'Uji pindah');
        $this->expectException(ModelNotFoundException::class);
        Livewire::test(RoomMap::class)->call('showCage', $from->id, $cage->id);
    }

    public function test_room_map_keeps_explicit_room_scope(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $location = $this->location(5);
        $this->expectException(ModelNotFoundException::class);
        Livewire::test(RoomMap::class)->set('room', 'OTHER')->call('showLocation', $location->id);
    }

    public function test_existing_rooms_mapping_preserves_barcodes_cages_and_existing_coordinates_and_is_repeatable(): void
    {
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);
        Location::create(['kode' => 'A-01-01', 'chamber' => 'A', 'baris' => '01', 'kolom' => 1, 'legacy_kode' => 'A-L1', 'kapasitas' => 1, 'status' => 'normal']);
        $a = Location::create(['kode' => 'A-L2', 'chamber' => 'A', 'level' => '2', 'kapasitas' => 1, 'status' => 'normal']);
        $b = Location::create(['kode' => 'B-L1', 'chamber' => 'B', 'kapasitas' => 1, 'status' => 'blocked']);
        $test = Location::create(['kode' => 'TEST-02-01', 'chamber' => 'TEST', 'baris' => '02', 'kolom' => 1, 'kapasitas' => 1, 'status' => 'normal']);
        $cage = $this->cage('MAP-EXISTING');
        app(FloorLocationService::class)->place($cage->id, $a->id, $user);
        $before = $cage->fresh()->getAttributes();
        $this->artisan('locations:map-existing-rooms')->assertSuccessful();
        $this->assertSame('TEST', $test->fresh()->chamber);
        $this->assertNull($a->fresh()->kolom);
        $this->artisan('locations:map-existing-rooms --apply')->assertSuccessful();
        $this->assertDatabaseHas('locations', ['id' => $a->id, 'kode' => 'A-01-02', 'legacy_kode' => 'A-L2', 'chamber' => 'A', 'baris' => '01', 'kolom' => 2]);
        $this->assertDatabaseHas('locations', ['id' => $b->id, 'kode' => 'B-01-01', 'status' => 'blocked']);
        $this->assertDatabaseHas('locations', ['id' => $test->id, 'kode' => 'C-02-01', 'legacy_kode' => 'TEST-02-01', 'chamber' => 'C', 'baris' => '02', 'kolom' => 1]);
        $this->assertSame($before, $cage->fresh()->getAttributes());
        $this->assertSame(0, StockMovement::count());
        $logs = ActivityLog::where('aksi', 'location.map')->count();
        $this->artisan('locations:map-existing-rooms --apply')->assertSuccessful();
        $this->assertSame($logs, ActivityLog::where('aksi', 'location.map')->count());
    }

    public function test_existing_rooms_mapping_rolls_back_if_test_and_c_coordinates_conflict(): void
    {
        Location::create(['kode' => 'A-L1', 'chamber' => 'A', 'kapasitas' => 1, 'status' => 'normal']);
        Location::create(['kode' => 'C-01-01', 'chamber' => 'C', 'baris' => '01', 'kolom' => 1, 'status' => 'normal']);
        Location::create(['kode' => 'TEST-01-01', 'chamber' => 'TEST', 'baris' => '01', 'kolom' => 1, 'status' => 'normal']);
        $this->artisan('locations:map-existing-rooms --apply')->assertFailed();
        $this->assertDatabaseHas('locations', ['kode' => 'A-L1', 'kolom' => null]);
        $this->assertDatabaseHas('locations', ['kode' => 'TEST-01-01', 'chamber' => 'TEST']);
    }

    public function test_numbering_rooms_preserves_all_prior_barcodes_and_cages_and_deletes_only_unreferenced_room_four(): void
    {
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);
        $a = Location::create(['kode' => 'A-01-01', 'chamber' => 'A', 'baris' => '01', 'kolom' => 1, 'legacy_kode' => 'A-L1', 'status' => 'normal']);
        $c = Location::create(['kode' => 'C-01-01', 'chamber' => 'C', 'baris' => '01', 'kolom' => 1, 'legacy_kode' => 'TEST-01-01', 'status' => 'normal']);
        $four = Location::create(['kode' => '4-01-01', 'chamber' => '4', 'baris' => '01', 'kolom' => 1, 'status' => 'normal']);
        $cage = $this->cage('NUMBER-A');
        app(FloorLocationService::class)->place($cage->id, $a->id, $user);
        $before = $cage->fresh()->getAttributes();
        $this->artisan('locations:number-rooms --delete-room-four')->assertSuccessful();
        $this->assertDatabaseHas('locations', ['id' => $four->id]);
        $this->artisan('locations:number-rooms --delete-room-four --apply')->assertSuccessful();
        $this->assertDatabaseMissing('locations', ['id' => $four->id]);
        $this->assertDatabaseHas('locations', ['id' => $a->id, 'kode' => '1-01-01', 'chamber' => '1', 'legacy_kode' => 'A-L1']);
        foreach (['A-01-01', 'A-L1', '1-01-01'] as $barcode) {
            $this->assertSame($a->id, Location::findByBarcode($barcode)?->id);
        }
        foreach (['C-01-01', 'TEST-01-01', '3-01-01'] as $barcode) {
            $this->assertSame($c->id, Location::findByBarcode($barcode)?->id);
        }
        $this->assertSame($before, $cage->fresh()->getAttributes());
        $this->artisan('locations:number-rooms --delete-room-four --apply')->assertSuccessful();
        $this->assertSame(2, Location::count());
    }

    public function test_numbering_aborts_if_room_four_contains_even_historical_cage_references(): void
    {
        $a = Location::create(['kode' => 'A-01-01', 'chamber' => 'A', 'baris' => '01', 'kolom' => 1, 'status' => 'normal']);
        $four = Location::create(['kode' => '4-01-01', 'chamber' => '4', 'baris' => '01', 'kolom' => 1, 'status' => 'normal']);
        $this->cage('NUMBER-FOUR')->update(['location_id' => $four->id, 'status' => CageStatus::OUT]);
        $this->artisan('locations:number-rooms --delete-room-four --apply')->assertFailed();
        $this->assertDatabaseHas('locations', ['id' => $four->id]);
        $this->assertSame('A-01-01', $a->fresh()->kode);
    }

    public function test_movement_history_keeps_audit_fields_and_role_visibility_with_newest_first(): void
    {
        $driver = User::factory()->forkliftDriver()->create();
        $admin = User::factory()->admin()->create();
        $from = $this->location(1);
        $to = $this->location(2);
        $cage = $this->cage('HISTORY-CAGE');
        $ids = [];
        foreach ([$driver, $admin, $driver] as $actor) {
            $ids[] = CageLocationMovement::create(['cage_id' => $cage->id,
                'from_location_id' => $from->id, 'to_location_id' => $to->id,
                'from_position' => 3, 'to_position' => 2, 'user_id' => $actor->id,
                'reason' => 'Rapikan jalur pengambilan'])->id;
        }
        $this->actingAs($driver);
        $page = Livewire::test(MoveCage::class)->assertSee('HISTORY-CAGE')
            ->assertSee('Rapikan jalur pengambilan')->assertSee($driver->name)
            ->assertSee('Level 3 → Level 2');
        $this->assertSame([$ids[2], $ids[0]], $page->instance()->history->modelKeys());
        $this->actingAs($admin);
        $this->assertSame(array_reverse($ids), Livewire::test(MoveCage::class)->instance()->history->modelKeys());
    }

    public function test_history_table_filters_search_actor_date_and_resets_without_leaking_other_operators(): void
    {
        $driver = User::factory()->forkliftDriver()->create();
        $admin = User::factory()->admin()->create();
        $from = $this->location(1);
        $to = $this->location(2);
        $cage = $this->cage('FILTER-CAGE');
        foreach ([$driver, $admin] as $actor) {
            $movement = CageLocationMovement::create(['cage_id' => $cage->id,
                'from_location_id' => $from->id, 'to_location_id' => $to->id,
                'from_position' => 3, 'to_position' => 1, 'user_id' => $actor->id,
                'reason' => $actor->id === $driver->id ? 'Rapikan rak' : 'Pindah untuk inspeksi']);
            if ($actor->id === $driver->id) {
                $movement->created_at = now()->subDay();
                $movement->save();
            }
        }
        $this->actingAs($admin);
        $page = Livewire::test(MoveCage::class);
        $this->assertSame(2, $page->instance()->historyTable->total());
        $page->set('historySearch', 'filter-cage');
        $this->assertSame(2, $page->instance()->historyTable->total());
        $page->set('historySearch', 'inspeksi');
        $this->assertSame(1, $page->instance()->historyTable->total());
        $page->call('resetHistoryFilters')->set('historyActor', (string) $driver->id)
            ->set('historyDate', now()->subDay()->format('Y-m-d'));
        $this->assertSame(1, $page->instance()->historyTable->total());
        $page->set('historyDate', today()->format('Y-m-d'));
        $this->assertSame(0, $page->instance()->historyTable->total());
        $page->call('resetHistoryFilters');
        $this->assertSame(2, $page->instance()->historyTable->total());
        $page->set('historyDate', '2026-02-31');
        $this->assertSame(0, $page->instance()->historyTable->total());
        $this->actingAs($driver);
        $restricted = Livewire::test(MoveCage::class)->set('historyActor', (string) $admin->id);
        $this->assertSame(0, $restricted->instance()->historyTable->total());
        $this->assertSame([$driver->id], $restricted->instance()->historyActors->modelKeys());
    }

    public function test_movement_history_uses_shared_pagination_with_page_size_and_filter_reset(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);
        $from = $this->location(1);
        $to = $this->location(2);
        $cage = $this->cage('PAGE-CAGE');
        foreach (range(1, 23) as $number) {
            CageLocationMovement::create(['cage_id' => $cage->id,
                'from_location_id' => $from->id, 'to_location_id' => $to->id,
                'from_position' => 1, 'to_position' => 1, 'user_id' => $user->id,
                'reason' => sprintf('Pagination movement %02d', $number)]);
        }
        $page = Livewire::test(MoveCage::class)->assertSee('kent-table-pagination', false)
            ->assertSee('historyPerPage', false)->assertSee('Pagination movement 23')
            ->assertDontSee('Pagination movement 13');
        $this->assertSame(10, $page->instance()->historyTable->perPage());
        $page->call('nextPage', 'movementHistoryPage')->assertSee('Pagination movement 13')
            ->assertDontSee('Pagination movement 23');
        $page->call('gotoPage', 3, 'movementHistoryPage')->assertSee('Pagination movement 01');
        $this->assertCount(3, $page->instance()->historyTable->items());
        $page->set('historyPerPage', 25)->assertSee('Pagination movement 23')->assertSee('Pagination movement 01');
        $this->assertSame(1, $page->instance()->historyTable->currentPage());
        $this->assertCount(23, $page->instance()->historyTable->items());
        $page->set('historyPerPage', 10)->call('nextPage', 'movementHistoryPage')
            ->set('historySearch', 'Pagination movement 23');
        $this->assertSame(1, $page->instance()->historyTable->currentPage());
        $this->assertSame(1, $page->instance()->historyTable->total());
        $page->set('historyPerPage', 9999)->assertSet('historyPerPage', 10);
        $page->set('historySearch', 'absent')->assertSee('0–0')->assertSee('dari 0');
    }
}
