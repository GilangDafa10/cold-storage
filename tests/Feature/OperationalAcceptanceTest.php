<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\InboundWork;
use App\Filament\Pages\OutboundWork;
use App\Livewire\Pda\Putaway;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\PricingType;
use App\Models\Product;
use App\Models\RateCard;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\InvoiceGenerationService;
use App\Services\OperationalDataQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OperationalAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    public static function stockModes(): array
    {
        return ['cartons with reweighed remainder' => [10, 4, 'dus'], 'weight without cartons' => [null, 40, 'kg']];
    }

    #[DataProvider('stockModes')]
    public function test_one_screen_intake_to_offline_loading_reconciles_data_and_monthly_invoice(?int $cartons, float $quantity, string $unit): void
    {
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-09-01 09:00:00'));
        $admin = User::factory()->admin()->create();
        $driver = User::factory()->forkliftDriver()->create();
        $gate = User::factory()->gateSecurity()->create();
        $customer = Customer::create(['kode' => 'UAT', 'nama' => 'PT Uji Terpadu', 'fifo_mode' => 'strict']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'UAT-SKU', 'deskripsi' => 'Produk UAT', 'uom' => $unit]);
        $pallet = PalletType::create(['nama' => 'UAT Pallet', 'tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'U-0001', 'barcode' => 'U-0001', 'pallet_type_id' => $pallet->id]);
        $location = Location::create(['kode' => '1-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 12, 'status' => 'normal']);
        RateCard::create(['customer_id' => $customer->id, 'pricing_type_id' => PricingType::where('nama', 'Storage - KG Daily')->value('id'), 'tarif' => 20, 'minimum' => 0]);

        $this->actingAs($admin);
        Livewire::test(InboundWork::class)->fillForm([
            'customer_id' => $customer->id, 'product_id' => $product->id, 'cage_asset_kode' => $asset->kode,
            'gross_kg' => 120, 'tare_kg' => 20, 'jumlah_dus' => $cartons, 'lot_no' => 'LOT-UAT', 'stock_status' => 'Normal', 'planned_location_id' => $location->id,
        ])->call('save')->assertHasNoFormErrors()->assertDispatched('inbound-label-requested')
            ->assertSet('data.customer_id', $customer->id)->assertSet('data.product_id', $product->id)->assertSet('data.cage_asset_kode', null);
        $cage = Cage::sole();
        $this->assertSame(CageStatus::PENDING, $cage->status);
        $this->assertNull($cage->location_id);
        $this->assertSame(0, $location->occupyingCages()->count());
        $label = route('inbound-cages.label', $cage);
        $this->get($label)->assertOk()->assertSee('1-01-01')->assertSee('U-0001');
        $this->get($label.'?download=1')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(1, Cage::count(), 'Reprint must not create another intake cycle.');

        $this->actingAs($driver);
        Livewire::test(Putaway::class)->call('scan', $asset->barcode)->assertSet('scannedLocationId', $location->id)
            ->call('savePutaway')->assertSet('status', 'success');
        $this->assertSame(1, $location->occupyingCages()->count());
        $identity = $cage->fresh()->only(['cage_asset_id', 'lot_no', 'tgl_masuk', 'location_id']);

        $this->travelTo(Carbon::parse('2026-09-30 23:58:00'));
        $this->actingAs($admin);
        Livewire::test(OutboundWork::class)->fillForm(['customer_id' => $customer->id,
            'lines' => [['product_id' => $product->id, 'qty_diminta' => $quantity, 'uom' => $unit]],
        ])->call('save')->assertHasNoFormErrors()->assertSee('1 tugas tersedia di Forklift');
        $order = OutboundOrder::sole();
        $pick = $order->picks()->sole();
        $this->assertTrue($order->dock_finalization);
        $this->assertEquals($quantity, OperationalDataQuery::stock()->sole()->reserved_qty);
        $this->assertSame('100.00', $cage->fresh()->net_kg, 'Allocation alone must not deduct stock.');

        $this->actingAs($driver);
        $device = (string) Str::uuid();
        $task = $this->postJson(url('cold-storage/pda/api/claim'), ['pick_id' => $pick->id, 'device_id' => $device])->assertOk()->json('data');
        $this->travelTo(Carbon::parse('2026-09-30 23:59:00'));
        $event = ['pick_id' => $pick->id, 'device_id' => $device, 'event_id' => (string) Str::uuid(),
            'claim_token' => $task['claim_token'], 'operation' => 'dock_exit', 'barcode' => $asset->barcode,
            'quantity' => $quantity, 'unit' => $unit, 'gross_remaining' => $cartons === null ? null : 80,
            'occurred_at' => now()->toISOString()];
        $this->postJson(url('cold-storage/pda/api/sync'), array_replace($event, ['barcode' => 'WRONG']))->assertStatus(409);
        $this->assertSame(0, StockMovement::where('tipe', 'OUT')->count());

        // An offline scan on September 30 is sent after midnight on October 1.
        $this->travelTo(Carbon::parse('2026-10-01 08:00:00'));
        $billing = app(InvoiceGenerationService::class);
        $this->assertNotNull($billing->previewForCustomer($customer, Carbon::parse('2026-09-01'))['blocked']);
        $receipt = $this->postJson(url('cold-storage/pda/api/sync'), $event)->assertOk()->json('data');
        $this->postJson(url('cold-storage/pda/api/sync'), $event)->assertOk()->assertJsonPath('data.event_id', $receipt['event_id']);
        $this->assertSame(1, StockMovement::where('tipe', 'OUT')->count());
        $this->assertSame('2026-09-30 23:59:00', $pick->fresh()->gateout_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-10-01', $pick->fresh()->gateout_recorded_at->toDateString());
        $this->assertEquals($identity, $cage->fresh()->only(array_keys($identity)));
        $this->assertSame('60.00', $cage->fresh()->net_kg);
        $this->assertSame($cartons === null ? null : 6, $cage->fresh()->jumlah_dus_sisa);
        $this->assertEquals(40, StockMovement::where('tipe', 'OUT')->sole()->net_kg);
        $this->assertSame('selesai', $order->fresh()->status);
        $this->assertSame(1, $location->occupyingCages()->count());

        $this->actingAs($gate);
        $this->postJson(url('cold-storage/pda/api/sync'), $event)->assertForbidden();
        $this->actingAs($admin);
        $this->assertEquals(100, OperationalDataQuery::inbound()->sole()->net_kg);
        $out = OperationalDataQuery::outbound()->sole();
        $this->assertEquals(40, $out->actual_kg);
        $this->assertSame('1-01-01', $out->location_code);
        $this->assertSame('Sudah keluar', $out->task_status);
        $this->assertEquals(60, OperationalDataQuery::stock()->sole()->net_kg);

        // 40 kg exited + 60 kg remaining, each stored for 30 inclusive days.
        $preview = $billing->previewForCustomer($customer, Carbon::parse('2026-09-01'));
        $this->assertNull($preview['blocked']);
        $this->assertEquals(60000, $preview['subtotal']);
        $invoice = $billing->generateForCustomer($customer, Carbon::parse('2026-09-01'))->sole();
        $this->assertEquals(60000, $invoice->subtotal);
        $this->assertSame('2026-09-30', $invoice->tanggal->toDateString());
        $this->assertSame('draft', $invoice->status);
        $this->assertFalse($invoice->canTransitionTo('terbit', $admin));
        $this->assertCount(0, $billing->generateForCustomer($customer, Carbon::parse('2026-09-01')));
        $this->assertSame(1, Invoice::count());
    }
}
