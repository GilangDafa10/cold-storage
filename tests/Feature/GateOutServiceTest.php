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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GateOutServiceTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    protected function makePickedCage(): Cage
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $palletType = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $inbound = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $location = Location::create(['kode' => 'A-01-1', 'chamber' => 'A']);
        $cageAsset = CageAsset::create(['kode' => 'CG-TEST-1', 'barcode' => 'CG-TEST-1', 'pallet_type_id' => $palletType->id]);

        $cage = Cage::create([
            'cage_asset_id' => $cageAsset->id,
            'inbound_id' => $inbound->id,
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'jumlah_dus_awal' => 20,
            'jumlah_dus_sisa' => 0,
            'pallet_type_id' => $palletType->id,
            'gross_kg' => 0,
            'tare_kg' => 20,
            'net_kg' => 0,
            'lot_no' => 'LOT1',
            'status' => CageStatus::PICKED->value,
            'location_id' => $location->id,
            'tgl_masuk' => now()->subDays(5),
        ]);

        $order = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $product->id, 'qty_diminta' => 20, 'uom' => 'dus']);
        Pick::create([
            'outbound_id' => $order->id,
            'outbound_line_id' => $line->id,
            'cage_id' => $cage->id,
            'dus_rencana' => 20,
            'dus_aktual' => 20,
            'net_kg_keluar' => 400,
            'picked_by' => $this->user->id,
            'picked_at' => now(),
        ]);

        return $cage;
    }

    public function test_gate_out_marks_cage_out_and_clears_location(): void
    {
        $cage = $this->makePickedCage();

        $pick = (new GateOutService)->execute('CG-TEST-1', $this->user);

        $this->assertNotNull($pick->gateout_at);
        $this->assertSame($this->user->id, $pick->gateout_by);

        $cage->refresh();
        $this->assertSame(CageStatus::OUT, $cage->status);
        $this->assertNull($cage->location_id);
    }

    public function test_unknown_barcode_is_rejected(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('not-found');

        (new GateOutService)->execute('TIDAK-ADA', $this->user);
    }

    public function test_cage_still_stored_cannot_gate_out(): void
    {
        $cage = $this->makePickedCage();
        $cage->update(['status' => CageStatus::STORED->value]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('not-ready');

        (new GateOutService)->execute('CG-TEST-1', $this->user);
    }

    public function test_already_out_cage_is_rejected_idempotently(): void
    {
        $cage = $this->makePickedCage();
        (new GateOutService)->execute('CG-TEST-1', $this->user);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('already-out');

        (new GateOutService)->execute('CG-TEST-1', $this->user);
    }

    public function test_partial_depleted_cage_already_out_cannot_gate_out_again(): void
    {
        // Cage yang habis lewat partial pick langsung OUT (lihat
        // PartialPickServiceTest) -- tidak boleh discan gate-out lagi.
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $palletType = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $inbound = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $cageAsset = CageAsset::create(['kode' => 'CG-PARTIAL-OUT', 'barcode' => 'CG-PARTIAL-OUT', 'pallet_type_id' => $palletType->id]);

        Cage::create([
            'cage_asset_id' => $cageAsset->id,
            'inbound_id' => $inbound->id,
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'jumlah_dus_awal' => 20,
            'jumlah_dus_sisa' => 0,
            'pallet_type_id' => $palletType->id,
            'gross_kg' => 0,
            'tare_kg' => 20,
            'net_kg' => 0,
            'lot_no' => 'LOT1',
            'status' => CageStatus::OUT->value,
            'location_id' => null,
            'tgl_masuk' => now()->subDays(5),
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('already-out');

        (new GateOutService)->execute('CG-PARTIAL-OUT', $this->user);
    }
}
