<?php

namespace Tests\Feature;

use App\Filament\Pages\InboundWork;
use App\Filament\Pages\Pengaturan;
use App\Filament\Resources\InboundOrderResource\Pages\EditInboundOrder;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Rules\ContainerNumber;
use App\Services\InboundIntakeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class InboundTransportRevisionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Customer $customer;

    private Product $product;

    private PalletType $pallet;

    private Location $location;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-11 18:00:00', 'Asia/Jakarta'));
        $this->withoutVite();
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
        $this->customer = Customer::create(['kode' => 'TRANS', 'nama' => 'PT Uji Identitas Truk']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'TRANS-SKU', 'deskripsi' => 'Uji', 'uom' => 'dus']);
        $this->pallet = PalletType::create(['nama' => 'Palet Trans', 'tare_kg' => 20]);
        $this->location = Location::create(['kode' => '1-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 20, 'status' => 'normal']);
    }

    private function data(array $extra = []): array
    {
        $code = 'TRANS-'.Str::upper(Str::random(8));
        CageAsset::create(['kode' => $code, 'barcode' => $code, 'pallet_type_id' => $this->pallet->id]);

        return array_replace(['customer_id' => $this->customer->id, 'product_id' => $this->product->id, 'cage_asset_kode' => $code,
            'gross_kg' => 120, 'tare_kg' => 20, 'jumlah_dus' => 10, 'planned_location_id' => $this->location->id,
            'container_no' => 'MNBU3649018', 'truck_plate' => 'B 9123 XY', 'customer_delivery_note_no' => 'SJ-CUSTOMER-001'], $extra);
    }

    private function store(array $data, ?int $orderId = null, ?string $token = null): Cage
    {
        return app(InboundIntakeService::class)->store($orderId, $data, $this->admin, $token ?? (string) Str::uuid());
    }

    public function test_container_is_normalized_and_default_lot_is_exactly_the_container_without_a_date_suffix(): void
    {
        $data = $this->data(['container_no' => 'mnbu 364901-8']);
        $token = (string) Str::uuid();
        $cage = $this->store($data, token: $token);
        $this->assertSame('MNBU3649018', $cage->lot_no);
        $this->assertSame('MNBU3649018', $cage->inboundOrder->container_no);
        $this->assertSame('B 9123 XY', $cage->inboundOrder->truck_plate);
        $this->assertSame('SJ-CUSTOMER-001', $cage->inboundOrder->customer_delivery_note_no);
        $this->assertSame($cage->id, $this->store($data, token: $token)->id);
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_iso_examples_and_zero_remainder_rule(): void
    {
        $this->assertSame(8, ContainerNumber::checkDigit('MNBU364901'));
        $this->assertSame(3, ContainerNumber::checkDigit('CSQU305438'));
        // Independent vectors for modulo 11 remainders 10 and 0, both encoded as digit 0.
        foreach (['CSQU0000070', 'CSQU0000090'] as $number) {
            $this->assertSame(0, ContainerNumber::checkDigit(substr($number, 0, 10)));
            $this->assertTrue(validator(['container_no' => $number], ['container_no' => [new ContainerNumber]])->passes());
        }
        $this->assertTrue(Setting::containerValidationEnabled());
    }

    public function test_invalid_checksum_format_and_client_setting_override_cannot_write_a_transaction(): void
    {
        foreach (['MNBU3649019', 'MNBU123', 'ABCX1234567', 'B 9123 XY'] as $number) {
            try {
                $this->store($this->data(['container_no' => $number, 'validate_container_numbers' => false]));
                $this->fail('Invalid container must be rejected');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('container_no', $e->errors());
            }
        }
        $this->assertDatabaseCount('inbound_orders', 0);
        $this->assertDatabaseCount('cages', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_lot_priority_delivery_note_then_plate_and_manual_customer_batch(): void
    {
        $note = $this->store($this->data(['container_no' => null]));
        $this->assertSame('SJ-CUSTOMER-001', $note->lot_no);
        $plate = $this->store($this->data(['container_no' => null, 'customer_delivery_note_no' => null]));
        $this->assertSame('B9123XY-20261111', $plate->lot_no);
        $manual = $this->store($this->data(['lot_no' => '  BATCH-client-2026  ']));
        $this->assertSame('BATCH-client-2026', $manual->lot_no);
        $withoutHeaders = $this->store($this->data(['container_no' => null, 'truck_plate' => null, 'customer_delivery_note_no' => null, 'lot_no' => 'BATCH-MANUAL']));
        $this->assertSame('BATCH-MANUAL', $withoutHeaders->lot_no);
    }

    public function test_missing_all_identifiers_requires_manual_lot_and_rolls_back_the_order(): void
    {
        try {
            $this->store($this->data(['container_no' => null, 'truck_plate' => null, 'customer_delivery_note_no' => null]));
            $this->fail('No internal order number should be invented as a shipment lot');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('lot_no', $e->errors());
        }
        $this->assertDatabaseCount('inbound_orders', 0);
        $this->assertDatabaseCount('cages', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_transport_identity_is_preserved_per_receipt_and_cannot_be_changed_in_a_later_cage_payload(): void
    {
        $first = $this->store($this->data(['container_no' => null, 'plugin_jam' => 2]));
        $second = $this->store($this->data(['container_no' => 'MNBU3649019', 'truck_plate' => 'D 9999 XX', 'customer_delivery_note_no' => 'CHANGED', 'plugin_jam' => 99]), $first->inbound_id);
        $this->assertSame($first->inbound_id, $second->inbound_id);
        $this->assertSame('SJ-CUSTOMER-001', $second->lot_no);
        $this->assertNull($second->inboundOrder->container_no);
        $this->assertSame('B 9123 XY', $second->inboundOrder->truck_plate);
        $this->assertSame('2.00', $second->inboundOrder->plugin_jam);
        $this->assertDatabaseCount('inbound_orders', 1);
    }

    public function test_plate_lot_uses_receipt_date_across_midnight_and_formats_explicit_times_in_wib(): void
    {
        $first = $this->store($this->data(['container_no' => null, 'customer_delivery_note_no' => null]));
        $this->travel(1)->days();
        $second = $this->store($this->data(), $first->inbound_id);
        $this->assertSame('B9123XY-20261111', $second->lot_no);
        $this->assertSame('B9123XY-20261112', $second->inboundOrder->defaultLot(Carbon::parse('2026-11-11 18:00:00', 'UTC')));
    }

    public function test_ui_saves_repeated_cages_keeps_header_fields_and_shows_invalid_container_on_the_field(): void
    {
        $page = Livewire::test(InboundWork::class)->fillForm($this->data(['container_no' => 'MNBU3649019']))
            ->call('save')->assertHasFormErrors(['container_no']);
        $page->fillForm(['container_no' => 'MNBU3649018'])->call('save')->assertHasNoFormErrors()->assertDispatched('inbound-label-requested')
            ->assertSet('data.container_no', 'MNBU3649018')->assertSet('data.truck_plate', 'B 9123 XY')
            ->assertSet('data.customer_delivery_note_no', 'SJ-CUSTOMER-001');
        $page->fillForm($this->data(['container_no' => 'MNBU3649019', 'truck_plate' => 'FAKE', 'customer_delivery_note_no' => 'FAKE']))
            ->call('save')->assertHasNoFormErrors()->assertSet('data.container_no', 'MNBU3649018')->assertSet('data.truck_plate', 'B 9123 XY');
        $this->assertSame(['MNBU3649018', 'MNBU3649018'], Cage::orderBy('id')->pluck('lot_no')->all());
        $this->assertDatabaseCount('inbound_orders', 1);
        $page->call('newReceipt')->assertSet('orderId', null)->assertSet('data.truck_plate', null)->assertSet('data.customer_delivery_note_no', null);
    }

    public function test_supervisor_can_disable_and_reenable_validation_without_stale_cache(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $this->actingAs($supervisor);
        $this->assertTrue(Setting::containerValidationEnabled());
        $page = Livewire::test(Pengaturan::class)->fillForm(['validate_container_numbers' => false])->call('save')->assertHasNoFormErrors();
        $this->assertFalse(Setting::containerValidationEnabled());
        $this->actingAs($this->admin);
        $this->assertSame('MNBU3649019', $this->store($this->data(['container_no' => 'MNBU3649019']))->lot_no);
        $this->actingAs($supervisor);
        $page->fillForm(['validate_container_numbers' => true])->call('save')->assertHasNoFormErrors();
        $this->assertTrue(Setting::containerValidationEnabled());
        $this->actingAs($this->admin);
        $this->expectException(ValidationException::class);
        $this->store($this->data(['container_no' => 'MNBU3649019']));
    }

    public function test_admin_cannot_change_setting_even_from_an_already_open_supervisor_component(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $page = Livewire::test(Pengaturan::class)->fillForm(['validate_container_numbers' => false]);
        $this->actingAs($this->admin);
        $page->call('save')->assertForbidden();
        $this->assertTrue(Setting::containerValidationEnabled());
    }

    public function test_legacy_container_is_not_revalidated_when_continuing_or_editing_an_unchanged_receipt(): void
    {
        $order = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today(), 'container_no' => 'TRUCK-LEGACY', 'status' => 'draft']);
        $cage = $this->store($this->data(), $order->id);
        $this->assertSame('TRUCK-LEGACY', $cage->lot_no);
        Livewire::test(EditInboundOrder::class, ['record' => $order->id])->fillForm(['supplier' => 'Supplier diperbarui'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('TRUCK-LEGACY', $order->fresh()->container_no);
        Livewire::test(EditInboundOrder::class, ['record' => $order->id])->fillForm(['container_no' => 'MNBU3649019'])->call('save')->assertHasFormErrors(['container_no']);
        $this->assertSame('TRUCK-LEGACY', $order->fresh()->container_no);
    }
}
