<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\PricingType;
use App\Models\Product;
use App\Models\RateCard;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\GateOutService;
use App\Services\InvoiceGenerationService;
use App\Services\PartialPickService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Billing C2b: tgl_keluar diisi saat cage OUT (gate-out), sekali, dan
 * menghentikan sewa bulanan.
 */
class CageTglKeluarTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Customer $customer;

    private Product $product;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->supervisor()->create();
        $this->customer = Customer::create(['kode' => 'C1', 'nama' => 'PT Uji']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'SKU1', 'deskripsi' => 'x', 'uom' => 'dus']);
    }

    private function cage(CageStatus $status, int $sisa, array $extra = []): Cage
    {
        $n = ++$this->n;
        $pallet = PalletType::create(['nama' => "P{$n}", 'tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => "K-{$n}", 'barcode' => "K-{$n}", 'pallet_type_id' => $pallet->id]);
        $order = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => '2026-05-05']);
        $loc = Location::create(['kode' => "4K-L{$n}", 'chamber' => '4K', 'level' => (string) $n]);

        return Cage::create(array_merge([
            'cage_asset_id' => $asset->id, 'inbound_id' => $order->id, 'product_id' => $this->product->id, 'customer_id' => $this->customer->id,
            'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => $sisa, 'pallet_type_id' => $pallet->id, 'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100,
            'lot_no' => 'L', 'status' => $status, 'stock_status' => 'Normal', 'tgl_masuk' => '2026-05-05', 'location_id' => $loc->id,
        ], $extra));
    }

    private function pick(Cage $cage, int $dus, bool $picked = false): Pick
    {
        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now()]);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $this->product->id, 'qty_diminta' => $dus, 'uom' => 'dus']);

        return Pick::create([
            'outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => $dus,
            'picked_at' => $picked ? now() : null,
        ]);
    }

    public function test_gate_out_of_picked_cage_sets_tgl_keluar_to_today(): void
    {
        Carbon::setTestNow('2026-09-25 10:00:00');
        $cage = $this->cage(CageStatus::PICKED, 0);
        $this->pick($cage, 10, true);

        app(GateOutService::class)->execute($cage->cage_id, $this->user);

        $cage->refresh();
        $this->assertSame(CageStatus::OUT, $cage->status);
        $this->assertSame('2026-09-25', $cage->tgl_keluar->toDateString());
        Carbon::setTestNow();
    }

    public function test_picked_but_not_yet_gated_out_has_no_tgl_keluar(): void
    {
        $cage = $this->cage(CageStatus::STORED, 10);
        $pick = $this->pick($cage, 10);

        (new PartialPickService)->execute($pick, 10, null, $this->user);

        $cage->refresh();
        $this->assertSame(CageStatus::PICKED, $cage->status);
        $this->assertNull($cage->tgl_keluar, 'PICKED masih menempati lokasi sampai gate-out');
    }

    public function test_depleting_partial_cage_goes_out_and_gets_tgl_keluar(): void
    {
        $cage = $this->cage(CageStatus::PARTIAL, 4, ['net_kg' => 40, 'gross_kg' => 60]);
        $pick = $this->pick($cage, 4);

        (new PartialPickService)->execute($pick, 4, null, $this->user);

        $cage->refresh();
        $this->assertSame(CageStatus::PICKED, $cage->status);
        $this->assertNull($cage->tgl_keluar);
        app(GateOutService::class)->execute($cage->barcode, $this->user);
        $cage->refresh();
        $this->assertSame(CageStatus::OUT, $cage->status);
        $this->assertNotNull($cage->tgl_keluar);
    }

    public function test_existing_tgl_keluar_is_never_overwritten(): void
    {
        $cage = $this->cage(CageStatus::PICKED, 0, ['tgl_keluar' => '2026-06-01']);

        $cage->update(['status' => CageStatus::OUT]);

        $this->assertSame('2026-06-01', $cage->fresh()->tgl_keluar->toDateString());
    }

    public function test_monthly_rent_stops_at_tgl_keluar_after_gate_out(): void
    {
        RateCard::create([
            'customer_id' => $this->customer->id, 'product_id' => null, 'pricing_type_id' => PricingType::where('nama', 'Storage - Pallet')->value('id'),
            'tarif' => 150000, 'minimum' => 0,
        ]);
        $cage = $this->cage(CageStatus::PICKED, 0, ['tgl_masuk' => '2026-05-05', 'tgl_keluar' => '2026-05-20']);

        $invoice = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-08-31'), strict: false)->first();

        // keluar 20 Mei: hanya 5-20 Mei (sisa 16 hari), bukan sampai Agustus
        $this->assertSame(1, $invoice->lines()->count());
        $this->assertSame(16, $invoice->lines()->first()->hari);
    }

    public function test_backfill_fills_out_cages_from_gateout_then_movement_then_updated_at(): void
    {
        $viaGate = $this->cage(CageStatus::OUT, 0);
        $pick = $this->pick($viaGate, 10, true);
        $pick->update(['gateout_at' => '2026-07-10 08:00:00']);
        $viaMovement = $this->cage(CageStatus::OUT, 0);
        StockMovement::create(['cage_id' => $viaMovement->id, 'tipe' => 'OUT', 'dus' => 10, 'net_kg' => 100, 'tanggal' => '2026-07-15']);
        $sudahAda = $this->cage(CageStatus::OUT, 0, ['tgl_keluar' => '2026-06-30']);
        DB::table('cages')->whereIn('id', [$viaGate->id, $viaMovement->id])->update(['tgl_keluar' => null]);

        $migration = require database_path('migrations/2026_09_25_020000_backfill_cages_tgl_keluar.php');
        $migration->up();
        $migration->up(); // idempoten

        $this->assertSame('2026-07-10', $viaGate->fresh()->tgl_keluar->toDateString());
        $this->assertSame('2026-07-15', $viaMovement->fresh()->tgl_keluar->toDateString());
        $this->assertSame('2026-06-30', $sudahAda->fresh()->tgl_keluar->toDateString());
    }
}
