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
use App\Models\Product;
use App\Models\User;
use App\Services\GateOutService;
use App\Services\PartialPickService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Review 2 Y2 (2026-09-07): "Status Outbound Order tidak otomatis
 * 'Selesai'" -- OUT-260907-0001 di review masih 'proses' walau semua
 * baris pick sudah discan & gate-out tuntas. Pola sama persis
 * InboundOrder::syncStatusFromCages() (D-7).
 */
class OutboundOrderStatusSyncTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Customer $customer;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
    }

    protected function makeCage(array $overrides = []): Cage
    {
        static $seq = 0;
        $seq++;

        $palletType = PalletType::create(['nama' => "Palet {$seq}", 'tare_kg' => 20]);
        $inbound = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now()]);
        $location = Location::create(['kode' => "A-01-{$seq}", 'chamber' => 'A']);
        $cageAsset = CageAsset::create(['kode' => "CG-TEST-{$seq}", 'barcode' => "CG-TEST-{$seq}", 'pallet_type_id' => $palletType->id]);

        return Cage::create(array_merge([
            'cage_asset_id' => $cageAsset->id,
            'inbound_id' => $inbound->id,
            'product_id' => $this->product->id,
            'customer_id' => $this->customer->id,
            'jumlah_dus_awal' => 20,
            'jumlah_dus_sisa' => 20,
            'pallet_type_id' => $palletType->id,
            'gross_kg' => 420,
            'tare_kg' => 20,
            'net_kg' => 400,
            'lot_no' => 'LOT1',
            'status' => CageStatus::STORED->value,
            'location_id' => $location->id,
            'tgl_masuk' => now()->subDays(10),
        ], $overrides));
    }

    public function test_order_stays_proses_after_pick_but_before_gate_out(): void
    {
        $cage = $this->makeCage();
        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now(), 'status' => 'proses']);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $this->product->id, 'qty_diminta' => 20, 'uom' => 'dus']);
        $pick = Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 20]);

        app(PartialPickService::class)->execute($pick, 20, null, $this->user);

        $this->assertSame('proses', $order->fresh()->status, 'belum gate-out -- masih proses');
    }

    public function test_order_becomes_selesai_after_full_pick_then_gate_out(): void
    {
        $cage = $this->makeCage();
        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now(), 'status' => 'proses']);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $this->product->id, 'qty_diminta' => 20, 'uom' => 'dus']);
        $pick = Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 20]);

        app(PartialPickService::class)->execute($pick, 20, null, $this->user);
        app(GateOutService::class)->execute($cage->barcode, $this->user);

        $this->assertSame('selesai', $order->fresh()->status);
    }

    /**
     * Cage yang SUDAH partial lalu sisa terakhirnya habis langsung jadi
     * OUT tanpa lewat gate-out sama sekali (lihat PartialPickService) --
     * order harus tetap bisa "selesai" walau tidak ada gate-out apa pun
     * untuk pick TERAKHIR itu.
     */
    public function test_order_becomes_selesai_when_final_partial_pick_depletes_cage_directly_to_out(): void
    {
        $cage = $this->makeCage(['status' => CageStatus::PARTIAL->value, 'jumlah_dus_sisa' => 5]);
        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now(), 'status' => 'proses']);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $this->product->id, 'qty_diminta' => 5, 'uom' => 'dus']);
        $pick = Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 5]);

        app(PartialPickService::class)->execute($pick, 5, null, $this->user);

        $cage->refresh();
        $this->assertSame(CageStatus::PICKED, $cage->status);
        $this->assertSame('proses', $order->fresh()->status);
        $this->assertNull($pick->fresh()->gateout_at);
        app(GateOutService::class)->execute($cage->barcode, $this->user);
        $this->assertSame('selesai', $order->fresh()->status);
    }

    public function test_order_with_multiple_picks_stays_proses_until_all_are_done(): void
    {
        $cageA = $this->makeCage();
        $cageB = $this->makeCage();
        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now(), 'status' => 'proses']);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $this->product->id, 'qty_diminta' => 40, 'uom' => 'dus']);
        $pickA = Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cageA->id, 'dus_rencana' => 20]);
        $pickB = Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cageB->id, 'dus_rencana' => 20]);

        app(PartialPickService::class)->execute($pickA, 20, null, $this->user);
        app(GateOutService::class)->execute($cageA->barcode, $this->user);

        $this->assertSame('proses', $order->fresh()->status, 'pickB belum sama sekali disentuh');

        app(PartialPickService::class)->execute($pickB, 20, null, $this->user);
        $this->assertSame('proses', $order->fresh()->status, 'pickB sudah dipick tapi belum gate-out');

        app(GateOutService::class)->execute($cageB->barcode, $this->user);
        $this->assertSame('selesai', $order->fresh()->status);
    }
}
