<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\LaporanStockByLocation;
use App\Filament\Pages\ScanPick;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Billing\BillingInputFactory;
use App\Services\CreateInboundCage;
use App\Services\FifoService;
use App\Services\GateOutService;
use App\Services\PartialPickService;
use App\Services\PdaPickService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class WeightOnlyStockTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Product $product;

    private PalletType $pallet;

    private InboundOrder $inbound;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->operator = User::factory()->supervisor()->create();
        $this->actingAs($this->operator);
        $this->customer = Customer::create(['kode' => 'KG', 'nama' => 'PT Stok Berat']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'CURAH', 'deskripsi' => 'Ikan Curah', 'uom' => 'kg']);
        $this->pallet = PalletType::create(['nama' => 'Palet', 'tare_kg' => 20]);
        $this->inbound = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today()]);
    }

    private function cage(float $kg = 300, array $extra = []): Cage
    {
        $number = CageAsset::count() + 1;
        $asset = CageAsset::create(['kode' => 'K-'.$number, 'barcode' => 'K-'.$number, 'pallet_type_id' => $this->pallet->id]);
        $location = Location::create(['kode' => 'L-'.$number, 'chamber' => '1']);

        return Cage::create(array_merge([
            'cage_asset_id' => $asset->id, 'inbound_id' => $this->inbound->id,
            'customer_id' => $this->customer->id, 'product_id' => $this->product->id,
            'pallet_type_id' => $this->pallet->id, 'jumlah_dus_awal' => null, 'jumlah_dus_sisa' => null,
            'gross_kg' => $kg + 20, 'tare_kg' => 20, 'net_kg' => $kg, 'lot_no' => 'LOT-KG',
            'tgl_masuk' => today()->subDays($number), 'status' => CageStatus::STORED,
            'stock_status' => 'Normal', 'location_id' => $location->id, 'placed_at' => now(),
        ], $extra));
    }

    private function order(float $kg, string $uom = 'kg'): OutboundOrder
    {
        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today()]);
        $order->lines()->create(['product_id' => $this->product->id, 'qty_diminta' => $kg, 'uom' => $uom]);

        return $order;
    }

    public function test_nullable_cartons_are_preserved_from_inbound_to_movement(): void
    {
        $asset = CageAsset::create(['kode' => 'K-IN', 'barcode' => 'K-IN', 'pallet_type_id' => $this->pallet->id]);
        $cage = app(CreateInboundCage::class)->handle($this->inbound, [
            'product_id' => $this->product->id, 'cage_asset_kode' => $asset->kode,
            'gross_kg' => 320, 'tare_kg' => 20, 'jumlah_dus' => null, 'lot_no' => 'LOT-IN', 'stock_status' => 'Normal',
        ]);
        $this->assertNull($cage->jumlah_dus_awal);
        $this->assertNull($cage->jumlah_dus_sisa);
        $this->assertSame('300.00', $cage->net_kg);
        $this->assertNull($cage->stockMovements()->firstOrFail()->dus);
        $this->assertSame(CageStatus::PENDING, $cage->status);
        $this->assertNull($cage->location_id);
    }

    public function test_fifo_reserves_real_kg_across_orders_without_carton_conversion(): void
    {
        $old = $this->cage(100.25, ['tgl_masuk' => today()->subDays(10)]);
        $new = $this->cage(200, ['tgl_masuk' => today()->subDays(1)]);
        $order = $this->order(120.50);
        $result = app(FifoService::class)->generatePickList($order)['lines'][0];
        $this->assertSame(120.50, $result['allocated_kg']);
        $this->assertSame(0.0, $result['shortage_kg']);
        $this->assertNull($result['allocated_dus']);
        $this->assertSame('100.25', $order->picks()->where('cage_id', $old->id)->firstOrFail()->net_kg_rencana);
        $this->assertSame('20.25', $order->picks()->where('cage_id', $new->id)->firstOrFail()->net_kg_rencana);
        $second = app(FifoService::class)->generatePickList($this->order(0.2, 'ton'))['lines'][0];
        $this->assertSame(179.75, $second['allocated_kg']);
        $this->assertSame(20.25, $second['shortage_kg']);
        $this->assertSame(0.0, $old->fresh()->kg_available);
        $this->assertNull($old->fresh()->qty_available);
        $this->assertSame(0.0, $new->fresh()->kg_available);
    }

    public function test_partial_kg_preserves_identity_and_retries_do_not_deduct_twice(): void
    {
        $cage = $this->cage();
        $before = $cage->only(['cage_asset_id', 'lot_no', 'tgl_masuk', 'location_id']);
        $order = $this->order(120);
        app(FifoService::class)->generatePickList($order);
        $pick = $order->picks()->firstOrFail();
        $result = app(PartialPickService::class)->executeWeight($pick, 120, $this->operator);
        $this->assertNull($result->dus_aktual);
        $this->assertSame('120.00', $result->net_kg_keluar);
        $this->assertSame('180.00', $cage->fresh()->net_kg);
        $this->assertSame('200.00', $cage->fresh()->gross_kg);
        $this->assertNull($cage->fresh()->jumlah_dus_sisa);
        $this->assertEquals($before, $cage->fresh()->only(array_keys($before)));
        $this->assertSame(CageStatus::PARTIAL, $cage->fresh()->status);
        $this->assertNull($cage->stockMovements()->firstOrFail()->dus);
        try {
            app(PartialPickService::class)->executeWeight($pick, 120, $this->operator);
            $this->fail('Retry must be rejected');
        } catch (\RuntimeException $error) {
            $this->assertSame('already-picked', $error->getMessage());
        }
        $this->assertSame(1, $cage->stockMovements()->where('tipe', 'OUT')->count());
        $this->assertSame('180.00', $cage->fresh()->net_kg);
        app(FifoService::class)->generatePickList($order);
        $this->assertSame(1, $order->picks()->count());
    }

    public function test_full_kg_pick_uses_existing_gate_flow_until_stage_three(): void
    {
        $cage = $this->cage(80.01);
        $order = $this->order(80.01);
        app(FifoService::class)->generatePickList($order);
        app(PartialPickService::class)->executeWeight($order->picks()->firstOrFail(), 80.01, $this->operator);
        $this->assertSame(CageStatus::PICKED, $cage->fresh()->status);
        $this->assertNull($cage->fresh()->tgl_keluar);
        app(GateOutService::class)->execute($cage->barcode, $this->operator);
        $this->assertSame(CageStatus::OUT, $cage->fresh()->status);
        $this->assertNull($cage->fresh()->location_id);
        $this->assertSame('selesai', $order->fresh()->status);
    }

    public function test_overallocation_invalid_weight_and_other_reservations_are_rejected(): void
    {
        $cage = $this->cage();
        $order = $this->order(120);
        app(FifoService::class)->generatePickList($order);
        $pick = $order->picks()->firstOrFail();
        foreach ([0, -1, INF, NAN, 120.001, 120.01, 301] as $invalid) {
            try {
                app(PartialPickService::class)->executeWeight($pick, $invalid, $this->operator);
                $this->fail('Invalid quantity was accepted');
            } catch (\RuntimeException $error) {
                $this->assertSame('invalid-quantity', $error->getMessage());
            }
        }
        app(FifoService::class)->generatePickList($this->order(180));
        $pick->update(['net_kg_rencana' => 200]);
        try {
            app(PartialPickService::class)->executeWeight($pick, 150, $this->operator);
            $this->fail('Reserved stock was taken');
        } catch (\RuntimeException $error) {
            $this->assertSame('stock-reserved', $error->getMessage());
        }
        $this->assertSame('300.00', $cage->fresh()->net_kg);
        $this->assertSame(0, StockMovement::count());
    }

    public function test_held_and_expired_weight_stock_is_not_allocated(): void
    {
        $this->cage(100, ['stock_status' => 'Hold']);
        $this->cage(100, ['expiry_date' => today()->subDay()]);
        $good = $this->cage(100);
        $result = app(FifoService::class)->generatePickList($this->order(150))['lines'][0];
        $this->assertSame(100.0, $result['allocated_kg']);
        $this->assertSame(50.0, $result['shortage_kg']);
        $this->assertSame(1, Pick::count());
        $this->assertSame($good->id, Pick::firstOrFail()->cage_id);
    }

    public function test_offline_fractional_kg_receipt_is_idempotent_and_keeps_billing_weight(): void
    {
        $this->travelTo(now()->startOfSecond());
        $cage = $this->cage();
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => null, 'net_kg' => 300,
            'tanggal' => $cage->tgl_masuk, 'user_id' => $this->operator->id]);
        $order = $this->order(120.25);
        app(FifoService::class)->generatePickList($order);
        $pick = $order->picks()->firstOrFail();
        $device = (string) Str::uuid();
        $service = app(PdaPickService::class);
        $task = $service->claim($pick, $this->operator, $device);
        $this->assertSame('kg', $task['unit']);
        $this->assertSame(120.25, $task['planned']);
        $event = ['event_id' => (string) Str::uuid(), 'device_id' => $device, 'claim_token' => $task['claim_token'],
            'unit' => 'kg', 'quantity' => 120.25, 'gross_remaining' => null, 'occurred_at' => now()->toIso8601String()];
        $receipt = $service->synchronize($pick, $this->operator, $event);
        $this->assertSame(120.25, $receipt['quantity']);
        $this->assertSame($receipt, $service->synchronize($pick, $this->operator, $event));
        $this->assertSame('179.75', $cage->fresh()->net_kg);
        $this->assertSame(1, $cage->stockMovements()->where('tipe', 'OUT')->count());
        $beforeGate = app(BillingInputFactory::class)->fromCage($cage->fresh());
        $this->assertSame(300.0, $beforeGate->kgAt(today()));
        app(GateOutService::class)->execute($cage->barcode, $this->operator);
        $afterGate = app(BillingInputFactory::class)->fromCage($cage->fresh());
        $this->assertSame(179.75, $afterGate->kgAt(today()));
        $this->expectException(ValidationException::class);
        $service->synchronize($pick, $this->operator, array_merge($event, ['quantity' => 120.26]));
    }

    public function test_current_scan_screen_handles_kg_without_asking_for_cartons_or_reweigh(): void
    {
        $cage = $this->cage();
        $order = $this->order(80.25);
        app(FifoService::class)->generatePickList($order);
        Livewire::test(ScanPick::class)->call('scan', $cage->barcode)
            ->assertSet('kgAktual', 80.25)->assertSee('Berat aktual keluar (kg)')
            ->call('confirmDus')->assertSet('step', 'confirm')->call('savePick')->assertSet('status', 'success');
        $this->assertSame('219.75', $cage->fresh()->net_kg);
        $this->assertNull($cage->fresh()->jumlah_dus_sisa);
    }

    public function test_oldest_weight_group_blocked_by_another_cage_does_not_skip_fifo(): void
    {
        $lower = $this->cage(100, ['tgl_masuk' => today()->subDays(10), 'stack_position' => 1]);
        $lower->location->update(['baris' => '01', 'kolom' => 1, 'kapasitas' => 3]);
        $this->cage(100, ['location_id' => $lower->location_id, 'stack_position' => 2,
            'stock_status' => 'Hold', 'tgl_masuk' => today()->subDays(1)]);
        $this->cage(100, ['tgl_masuk' => today()->subDays(1)]);
        $result = app(FifoService::class)->generatePickList($this->order(50))['lines'][0];
        $this->assertSame(0.0, $result['allocated_kg']);
        $this->assertSame(50.0, $result['shortage_kg']);
        $this->assertNotNull($result['fifo_warning']);
        $this->assertSame(0, Pick::count());
    }

    public function test_weight_balance_and_reservations_are_available_on_stock_report(): void
    {
        $cage = $this->cage();
        app(FifoService::class)->generatePickList($this->order(80.25));
        Livewire::test(LaporanStockByLocation::class)
            ->assertCanSeeTableRecords([$cage])
            ->assertTableColumnStateSet('jumlah_dus_sisa', null, $cage)
            ->assertTableColumnStateSet('reserved_kg', 80.25, $cage)
            ->assertTableColumnStateSet('unreserved_kg', 219.75, $cage);
        $row = LaporanStockByLocation::reportQuery()->findOrFail($cage->id);
        $html = view('pdf.laporan-stock-by-location', ['rows' => collect([$row])])->render();
        $this->assertStringContainsString('80.25 kg', $html);
        $this->assertStringContainsString('219.75 kg', $html);
        $this->assertNull($row->qty_available);
    }

    public function test_legacy_carton_stock_keeps_conversion_even_when_product_uom_is_kg(): void
    {
        $this->product->update(['berat_per_dus' => 10]);
        $this->cage(100, ['jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10]);
        $result = app(FifoService::class)->generatePickList($this->order(25))['lines'][0];
        $this->assertSame(3, $result['allocated_dus']);
        $this->assertSame(0, $result['shortage_dus']);
        $this->assertNull(Pick::firstOrFail()->net_kg_rencana);
    }

    public function test_completed_weight_pick_keeps_its_basis_when_product_uom_was_dus(): void
    {
        $this->product->update(['uom' => 'dus']);
        $cage = $this->cage(100);
        $order = $this->order(100);
        app(FifoService::class)->generatePickList($order);
        app(PartialPickService::class)->executeWeight($order->picks()->firstOrFail(), 100, $this->operator);
        $result = app(FifoService::class)->generatePickList($order)['lines'][0];
        $this->assertSame(100.0, $result['allocated_kg']);
        $this->assertSame(0.0, $result['shortage_kg']);
        $this->assertSame(1, $order->picks()->count());
    }
}
