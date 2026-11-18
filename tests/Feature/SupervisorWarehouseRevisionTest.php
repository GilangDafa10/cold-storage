<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\LogAktivitas;
use App\Filament\Pages\RoomMap;
use App\Filament\Pages\ScanPutaway;
use App\Filament\Resources\LocationResource\Pages\EditLocation;
use App\Filament\Resources\LocationResource\Pages\ListLocations;
use App\Models\ActivityLog;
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
use App\Services\FloorLocationService;
use App\Services\InboundIntakeService;
use App\Services\LocationSuggestionService;
use App\Services\PickOverrideService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SupervisorWarehouseRevisionTest extends TestCase
{
    use RefreshDatabase;

    private User $supervisor;

    private Customer $customer;

    private Product $product;

    private PalletType $pallet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->supervisor = User::factory()->supervisor()->create();
        $this->actingAs($this->supervisor);
        $this->customer = Customer::create(['kode' => 'SPV', 'nama' => 'PT Supervisor']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'SPV-SKU', 'deskripsi' => 'Produk uji', 'uom' => 'dus']);
        $this->pallet = PalletType::create(['nama' => 'Palet SPV', 'tare_kg' => 20]);
    }

    private function location(int $column, array $extra = []): Location
    {
        return Location::create(array_merge(['kode' => Location::composeKode('1', 1, $column), 'chamber' => '1', 'baris' => '01', 'kolom' => $column, 'kapasitas' => 10, 'status' => 'normal'], $extra));
    }

    private function cage(array $extra = []): Cage
    {
        $code = 'SPV-'.Str::upper(Str::random(8));
        $asset = CageAsset::create(['kode' => $code, 'barcode' => $code, 'pallet_type_id' => $this->pallet->id]);
        $order = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today()]);

        return Cage::create(array_merge(['cage_asset_id' => $asset->id, 'inbound_id' => $order->id, 'customer_id' => $this->customer->id, 'product_id' => $this->product->id, 'pallet_type_id' => $this->pallet->id,
            'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100, 'lot_no' => 'SPV', 'status' => CageStatus::PENDING, 'stock_status' => 'Normal', 'tgl_masuk' => today()], $extra));
    }

    private function reject(callable $operation, string $field): void
    {
        try {
            $operation();
            $this->fail('Operasi ini harus ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
    }

    public function test_partial_and_unlimited_locations_are_occupied_and_filter_matches(): void
    {
        $partial = $this->location(1);
        $unlimited = $this->location(2, ['kapasitas' => null]);
        $empty = $this->location(3);
        foreach ([$partial, $unlimited] as $location) {
            app(FloorLocationService::class)->place($this->cage()->id, $location->id, $this->supervisor);
            $this->assertSame('terisi', $location->occupancyStatus());
        }
        Livewire::test(ListLocations::class)->filterTable('occupancy_status', 'terisi')->assertCanSeeTableRecords([$partial, $unlimited])->assertCanNotSeeTableRecords([$empty]);
        Livewire::test(ListLocations::class)->filterTable('occupancy_status', 'kosong')->assertCanSeeTableRecords([$empty])->assertCanNotSeeTableRecords([$partial, $unlimited]);
    }

    public function test_supervisor_saves_location_metadata_in_form_and_audit(): void
    {
        $location = $this->location(1);
        Livewire::test(EditLocation::class, ['record' => $location->id])->fillForm(['location_type' => 'rack', 'storage_zone' => 'Halal', 'assigned_customer_id' => $this->customer->id])->call('save')->assertHasNoFormErrors();
        $this->assertDatabaseHas('locations', ['id' => $location->id, 'location_type' => 'rack', 'storage_zone' => 'Halal', 'assigned_customer_id' => $this->customer->id]);
        $log = ActivityLog::where('aksi', 'location.settings')->sole();
        $this->assertSame('floor', $log->metadata['before']['location_type']);
        $this->assertSame('rack', $log->metadata['after']['location_type']);
        $this->assertSame($this->supervisor->id, $log->user_id);
    }

    public function test_admin_cannot_change_supervisor_storage_settings(): void
    {
        $location = $this->location(1);
        $this->actingAs(User::factory()->admin()->create());
        try {
            $location->update(['storage_zone' => 'Ikan']);
            $this->fail('Admin tidak boleh mengubah pengaturan khusus Supervisor.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertNull($location->fresh()->storage_zone);
    }

    public function test_customer_designation_rejects_occupied_or_reserved_other_customer(): void
    {
        $location = $this->location(1);
        $other = Customer::create(['kode' => 'OTHER', 'nama' => 'Customer lain']);
        $cage = $this->cage(['planned_location_id' => $location->id]);
        $this->reject(fn () => $location->update(['assigned_customer_id' => $other->id]), 'assigned_customer_id');
        app(FloorLocationService::class)->place($cage->id, $location->id, $this->supervisor);
        $this->reject(fn () => $location->fresh()->update(['assigned_customer_id' => $other->id]), 'assigned_customer_id');
        $this->assertNull($location->fresh()->assigned_customer_id);
    }

    public function test_suggestions_avoid_other_customer_designations_and_mixed_reservations(): void
    {
        $other = Customer::create(['kode' => 'OTHER', 'nama' => 'Customer lain']);
        $reserved = $this->location(1, ['assigned_customer_id' => $other->id]);
        $mixed = $this->location(2);
        $otherSku = Product::create(['customer_id' => $this->customer->id, 'kode' => 'OTHER-SKU', 'deskripsi' => 'Lain', 'uom' => 'dus']);
        $this->cage(['planned_location_id' => $mixed->id, 'product_id' => $otherSku->id]);
        $valid = $this->location(3, ['assigned_customer_id' => $this->customer->id]);
        $cage = $this->cage(['planned_location_id' => $reserved->id]);
        $this->assertSame($valid->id, app(LocationSuggestionService::class)->suggest($cage)->id);
        $temporary = Product::create(['customer_id' => $this->customer->id, 'kode' => 'UNKNOWN', 'deskripsi' => 'Belum diketahui', 'uom' => 'dus', 'is_temporary' => true]);
        $cage->update(['product_id' => $temporary->id, 'planned_location_id' => null]);
        $this->assertSame($valid->id, app(LocationSuggestionService::class)->suggest($cage->fresh())->id);
    }

    public function test_mixed_putaway_requires_reason_even_when_planned_and_audits_override(): void
    {
        $location = $this->location(1);
        app(FloorLocationService::class)->place($this->cage()->id, $location->id, $this->supervisor);
        $otherSku = Product::create(['customer_id' => $this->customer->id, 'kode' => 'OTHER', 'deskripsi' => 'Lain', 'uom' => 'dus']);
        $cage = $this->cage(['product_id' => $otherSku->id, 'planned_location_id' => $location->id]);
        $this->reject(fn () => app(FloorLocationService::class)->place($cage->id, $location->id, $this->supervisor), 'reason');
        $this->assertSame(CageStatus::PENDING, $cage->fresh()->status);
        app(FloorLocationService::class)->place($cage->id, $location->id, $this->supervisor, 'Penempatan sementara disetujui');
        $this->assertSame(2, $cage->fresh()->stack_position);
        $this->assertTrue(ActivityLog::where('aksi', 'putaway.scan')->latest('id')->first()->metadata['mixed_storage']);
    }

    public function test_putaway_mobile_warns_before_mixing_and_requires_reason(): void
    {
        $location = $this->location(1);
        app(FloorLocationService::class)->place($this->cage()->id, $location->id, $this->supervisor);
        $otherSku = Product::create(['customer_id' => $this->customer->id, 'kode' => 'OTHER', 'deskripsi' => 'Lain', 'uom' => 'dus']);
        $cage = $this->cage(['product_id' => $otherSku->id]);
        Livewire::test(ScanPutaway::class)->call('scan', $cage->barcode)->call('scan', $location->kode)
            ->assertSee('Petak berisi atau dipesan customer/SKU lain')->call('savePutaway')->assertSet('status', 'error')
            ->set('reason', 'campur_disetujui')->call('savePutaway')->assertSet('status', 'success');
        $this->assertSame($location->id, $cage->fresh()->location_id);
    }

    public function test_putaway_move_and_intake_cannot_bypass_customer_designation(): void
    {
        $other = Customer::create(['kode' => 'OTHER', 'nama' => 'Customer lain']);
        $reserved = $this->location(1, ['assigned_customer_id' => $other->id]);
        $source = $this->location(2);
        $cage = $this->cage();
        $this->reject(fn () => app(FloorLocationService::class)->place($cage->id, $reserved->id, $this->supervisor, 'Alasan tetap tidak membolehkan'), 'scannedLocationId');
        $this->reject(fn () => app(InboundIntakeService::class)->store(null, ['customer_id' => $this->customer->id, 'product_id' => $this->product->id, 'planned_location_id' => $reserved->id, 'cage_asset_kode' => $cage->cage_id, 'gross_kg' => 120, 'jumlah_dus' => 10], $this->supervisor, (string) Str::uuid()), 'planned_location_id');
        app(FloorLocationService::class)->place($cage->id, $source->id, $this->supervisor);
        $this->reject(fn () => app(FloorLocationService::class)->move($cage->fresh(), $reserved, $this->supervisor, 'Alasan pindah yang valid'), 'destinationId');
        $this->assertSame($source->id, $cage->fresh()->location_id);
    }

    public function test_map_contains_customer_sku_cage_and_level_for_each_stack(): void
    {
        config(['app.rack_storage_enabled' => true]);
        $location = $this->location(1, ['location_type' => 'rack', 'storage_zone' => 'Ikan', 'assigned_customer_id' => $this->customer->id]);
        $cage = $this->cage();
        app(FloorLocationService::class)->place($cage->id, $location->id, $this->supervisor);
        $page = new RoomMap;
        $data = $page->mapData()[0];
        $this->assertSame('Rak', $data['location_type']);
        $this->assertSame('Ikan', $data['storage_zone']);
        $this->assertSame('PT Supervisor', $data['assigned_customer']);
        $this->assertSame('PT Supervisor', $data['cages'][0]['customer']);
        $this->assertSame('SPV-SKU', $data['cages'][0]['sku']);
        $this->assertSame($cage->cage_id, $data['cages'][0]['code']);
        $this->assertSame(1, $data['cages'][0]['level']);
    }

    public function test_newer_fifo_override_requires_supervisor_and_records_before_after_reason(): void
    {
        $old = $this->cage(['status' => CageStatus::STORED, 'tgl_masuk' => today()->subDays(8)]);
        $new = $this->cage(['status' => CageStatus::STORED, 'tgl_masuk' => today()]);
        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today()]);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $this->product->id, 'qty_diminta' => 5, 'uom' => 'dus']);
        $pick = Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $old->id, 'dus_rencana' => 5]);
        $this->actingAs(User::factory()->admin()->create());
        $this->assertFalse(app(PickOverrideService::class)->candidates($pick)->whereKey($new->id)->exists());
        $this->reject(fn () => app(PickOverrideService::class)->replace($pick, $new->id, 'Prioritaskan stok mudah diakses'), 'cage_id');
        $this->assertSame($old->id, $pick->fresh()->cage_id);
        $this->actingAs($this->supervisor);
        $this->reject(fn () => app(PickOverrideService::class)->replace($pick, $new->id, ' '), 'alasan_override');
        app(PickOverrideService::class)->replace($pick, $new->id, 'Prioritaskan stok mudah diakses');
        $log = ActivityLog::where('aksi', 'outbound.override_cage')->sole();
        $this->assertTrue($log->metadata['fifo_exception']);
        $this->assertSame($old->id, $log->metadata['previous_cage_id']);
        $this->assertSame($new->id, $log->metadata['replacement_cage_id']);
        $this->assertSame('Prioritaskan stok mudah diakses', $log->metadata['reason']);
        $this->assertSame($this->supervisor->id, $log->user_id);
        $this->assertStringContainsString('Pengecualian FIFO oleh Supervisor', $pick->fresh()->fifo_selection_reason);
        Livewire::test(LogAktivitas::class)->assertSee('Prioritaskan stok mudah diakses')->assertSee($old->cage_id)->assertSee($new->cage_id);
    }
}
