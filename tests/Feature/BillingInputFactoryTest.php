<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\InvoiceLine;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\PricingType;
use App\Models\Product;
use App\Models\RateCard;
use App\Models\StockMovement;
use App\Services\Billing\BillingCalculator;
use App\Services\Billing\BillingInputFactory;
use App\Services\Billing\BillingRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Billing C3: jembatan DB -> BillingCalculator (tanggal keluar = gate-out).
 */
class BillingInputFactoryTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = Customer::create(['kode' => 'C1', 'nama' => 'PT Uji']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'HQ 45', 'deskripsi' => 'x', 'uom' => 'dus']);
    }

    private function cage(array $extra = []): Cage
    {
        $pallet = PalletType::create(['nama' => 'P', 'tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'A-0001', 'barcode' => 'A-0001', 'pallet_type_id' => $pallet->id]);
        $order = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => '2026-08-10']);

        $cage = Cage::create(array_merge([
            'cage_asset_id' => $asset->id, 'inbound_id' => $order->id, 'product_id' => $this->product->id, 'customer_id' => $this->customer->id,
            'jumlah_dus_awal' => 40, 'jumlah_dus_sisa' => 40, 'pallet_type_id' => $pallet->id, 'gross_kg' => 820, 'tare_kg' => 20, 'net_kg' => 800,
            'lot_no' => 'L', 'status' => CageStatus::STORED, 'stock_status' => 'Normal', 'tgl_masuk' => '2026-08-10',
        ], $extra));
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => 40, 'net_kg' => 800, 'tanggal' => '2026-08-10']);

        return $cage;
    }

    private function pick(Cage $cage, float $kg, ?string $gateout): StockMovement
    {
        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => '2026-09-01']);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $this->product->id, 'qty_diminta' => 1, 'uom' => 'dus']);
        $pick = Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 1, 'picked_at' => '2026-09-01 08:00:00', 'gateout_at' => $gateout]);

        return StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 1, 'net_kg' => $kg, 'tanggal' => '2026-09-01', 'ref_type' => 'pick', 'ref_id' => $pick->id]);
    }

    public function test_exit_date_is_gate_out_date_not_pick_date(): void
    {
        $cage = $this->cage();
        $this->pick($cage, 300, '2026-09-05 14:00:00'); // dipick 1 Sep, gate-out 5 Sep

        $input = app(BillingInputFactory::class)->fromCage($cage);

        $this->assertCount(1, $input->exits);
        $this->assertSame('2026-09-05', $input->exits[0]->tanggal->toDateString());
        $this->assertSame(300.0, $input->exits[0]->kg);
        $this->assertSame(800.0, $input->initialKg);
    }

    public function test_picked_but_not_gated_out_is_not_an_exit_yet_and_stays_in_remaining_kg(): void
    {
        $cage = $this->cage(['status' => CageStatus::PICKED]);
        $this->pick($cage, 800, null);

        $input = app(BillingInputFactory::class)->fromCage($cage);

        $this->assertSame([], $input->exits);
        $this->assertSame(800.0, $input->kgAt(Carbon::parse('2026-09-30')));
    }

    public function test_out_cage_without_gate_out_uses_tgl_keluar(): void
    {
        $cage = $this->cage(['status' => CageStatus::OUT, 'tgl_keluar' => '2026-09-18', 'jumlah_dus_sisa' => 0, 'net_kg' => 0]);
        $this->pick($cage, 800, null); // pick terakhir cage PARTIAL yang langsung OUT

        $input = app(BillingInputFactory::class)->fromCage($cage);

        $this->assertSame('2026-09-18', $input->exits[0]->tanggal->toDateString());
    }

    public function test_movement_without_pick_reference_uses_movement_date(): void
    {
        $cage = $this->cage();
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 1, 'net_kg' => 100, 'tanggal' => '2026-09-09']);

        $this->assertSame('2026-09-09', app(BillingInputFactory::class)->fromCage($cage)->exits[0]->tanggal->toDateString());
    }

    public function test_initial_kg_falls_back_when_no_in_movement(): void
    {
        $cage = $this->cage();
        StockMovement::where('cage_id', $cage->id)->where('tipe', 'IN')->delete();

        $this->assertSame(800.0, app(BillingInputFactory::class)->fromCage($cage)->initialKg);
    }

    public function test_end_to_end_db_cage_through_calculator_matches_hand_calculation(): void
    {
        $cage = $this->cage();
        $this->pick($cage, 300, '2026-09-05 14:00:00');
        RateCard::create([
            'customer_id' => $this->customer->id, 'product_id' => null,
            'pricing_type_id' => PricingType::where('nama', 'Storage - KG Daily')->value('id'), 'tarif' => 20, 'minimum' => 0, 'biaya_handling' => 0,
        ]);
        $factory = app(BillingInputFactory::class);
        $rate = $factory->rateFrom(RateCard::with('pricingType')->firstOrFail());

        $lines = app(BillingCalculator::class)->calculate($factory->fromCage($cage), $rate, Carbon::parse('2026-09-15'));

        // keluar 300 kg gate-out 5 Sep: 5 hari -> floor 10 -> 300 x 10 x 20 = 60.000
        // sisa 500 kg x 30 hari x 20 = 300.000
        $this->assertSame([60000.0, 300000.0], [$lines[0]->jumlah, $lines[1]->jumlah]);
        $this->assertSame(10, $rate->minimumHari, 'minimum_hari Storage - KG Daily = 10');
    }

    public function test_calculator_does_not_write_to_the_database(): void
    {
        $cage = $this->cage();
        $before = [Cage::count(), InvoiceLine::count(), StockMovement::count(), $cage->fresh()->updated_at->toIso8601String()];
        $factory = app(BillingInputFactory::class);
        $rate = new BillingRate('per_event_per_day', 20);

        app(BillingCalculator::class)->calculate($factory->fromCage($cage), $rate, Carbon::parse('2026-09-15'));

        $this->assertSame($before, [Cage::count(), InvoiceLine::count(), StockMovement::count(), $cage->fresh()->updated_at->toIso8601String()]);
    }
}
