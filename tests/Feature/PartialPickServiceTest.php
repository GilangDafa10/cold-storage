<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\PartialPickService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PartialPickServiceTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Location $location;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->location = Location::create(['kode' => 'A-01-1', 'chamber' => 'A']);
    }

    protected function makeCageAndPick(array $cageOverrides = []): Pick
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $palletType = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $inbound = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $originalTglMasuk = now()->subDays(10)->startOfDay();

        $cage = Cage::create(array_merge([
            'cage_id' => 'CG-TEST-1',
            'barcode' => 'CG-TEST-1',
            'inbound_id' => $inbound->id,
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'jumlah_dus_awal' => 20,
            'jumlah_dus_sisa' => 20,
            'pallet_type_id' => $palletType->id,
            'gross_kg' => 420,
            'tare_kg' => 20,
            'net_kg' => 400,
            'lot_no' => 'LOT1',
            'status' => CageStatus::STORED->value,
            'location_id' => $this->location->id,
            'tgl_masuk' => $originalTglMasuk,
        ], $cageOverrides));

        $order = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $product->id, 'qty_diminta' => 20, 'uom' => 'dus']);

        return Pick::create([
            'outbound_id' => $order->id,
            'outbound_line_id' => $line->id,
            'cage_id' => $cage->id,
            'dus_rencana' => $cage->jumlah_dus_sisa,
        ]);
    }

    public function test_full_pick_from_stored_cage_becomes_picked_not_out(): void
    {
        $pick = $this->makeCageAndPick();
        $cage = $pick->cage;

        $result = (new PartialPickService)->execute($pick, 20, null, $this->user);

        $cage->refresh();
        $this->assertSame(CageStatus::PICKED, $cage->status);
        $this->assertSame($this->location->id, $cage->location_id, 'lokasi belum kosong sebelum gate-out');
        $this->assertSame(0, $cage->jumlah_dus_sisa);
        $this->assertSame('0.00', (string) $cage->net_kg);
        $this->assertSame(20, $result->dus_aktual);
        $this->assertEquals(400.00, $result->net_kg_keluar);
        $this->assertNotNull($result->picked_at);
        $this->assertSame($this->user->id, $result->picked_by);

        $this->assertDatabaseHas('stock_movements', [
            'cage_id' => $cage->id,
            'tipe' => 'OUT',
            'dus' => 20,
            'net_kg' => '400.00',
        ]);
    }

    public function test_partial_pick_keeps_cage_id_barcode_and_tgl_masuk_unchanged(): void
    {
        $originalTglMasuk = now()->subDays(10)->startOfDay();
        $pick = $this->makeCageAndPick(['tgl_masuk' => $originalTglMasuk]);
        $cage = $pick->cage;
        $originalCageId = $cage->cage_id;
        $originalBarcode = $cage->barcode;

        // Ambil 12 dari 20 dus, sisa ditimbang ulang: gross baru 190kg
        // (tare 20kg -> net sisa 170kg). Net keluar = 400 - 170 = 230kg.
        (new PartialPickService)->execute($pick, 12, 190, $this->user);

        $cage->refresh();
        $this->assertSame(CageStatus::PARTIAL, $cage->status);
        $this->assertSame(8, $cage->jumlah_dus_sisa);
        $this->assertSame($originalCageId, $cage->cage_id, 'Cage ID tidak boleh berubah saat partial pick');
        $this->assertSame($originalBarcode, $cage->barcode, 'Barcode tidak boleh berubah saat partial pick');
        $this->assertTrue($cage->tgl_masuk->isSameDay($originalTglMasuk), 'tgl_masuk tidak boleh berubah saat partial pick — invarian FIFO');
        $this->assertSame($this->location->id, $cage->location_id, 'Cage sisa kembali/tetap di lokasi semula');
        $this->assertEquals(190.00, $cage->gross_kg);
        $this->assertEquals(170.00, $cage->net_kg);

        $pick->refresh();
        $this->assertEquals(230.00, $pick->net_kg_keluar);
        $this->assertEquals(190.00, $pick->gross_kg_sisa);
        $this->assertEquals(170.00, $pick->net_kg_sisa);
    }

    public function test_depleting_an_already_partial_cage_goes_straight_to_out_and_clears_location(): void
    {
        $pick = $this->makeCageAndPick([
            'status' => CageStatus::PARTIAL->value,
            'jumlah_dus_sisa' => 8,
            'gross_kg' => 190,
            'net_kg' => 170,
        ]);

        // Habiskan sisa 8 dus terakhir -- prd.md §5.4.1: langsung OUT +
        // lokasi kosong, TANPA lewat status PICKED / tanpa nunggu gate-out
        // lagi untuk cage spesifik ini.
        (new PartialPickService)->execute($pick, 8, null, $this->user);

        $cage = $pick->cage->fresh();
        $this->assertSame(CageStatus::OUT, $cage->status);
        $this->assertNull($cage->location_id);
        $this->assertSame(0, $cage->jumlah_dus_sisa);
    }

    public function test_repeated_partial_picks_on_same_cage_write_separate_stock_movement_rows(): void
    {
        $pick1 = $this->makeCageAndPick();
        $cage = $pick1->cage;

        (new PartialPickService)->execute($pick1, 5, 340, $this->user); // ambil 5, sisa gross 340 (net 320)

        $order = $pick1->outboundOrder;
        $line2 = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $cage->product_id, 'qty_diminta' => 5, 'uom' => 'dus']);
        $pick2 = Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line2->id, 'cage_id' => $cage->id, 'dus_rencana' => 5]);

        (new PartialPickService)->execute($pick2, 5, 220, $this->user); // ambil 5 lagi, sisa gross 220 (net 200)

        $line3 = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $cage->product_id, 'qty_diminta' => 10, 'uom' => 'dus']);
        $pick3 = Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line3->id, 'cage_id' => $cage->id, 'dus_rencana' => 10]);

        (new PartialPickService)->execute($pick3, 10, null, $this->user); // habiskan sisa 10 dus terakhir

        $movements = StockMovement::where('cage_id', $cage->id)->orderBy('id')->get();
        $this->assertCount(3, $movements, 'Satu cage keluar 3x harus jadi 3 baris movement, bukan digabung (AGENTS-developer-B.md §4 poin 10)');
        $this->assertEquals(80.00, $movements[0]->net_kg); // 400 - 320
        $this->assertEquals(120.00, $movements[1]->net_kg); // 320 - 200
        $this->assertEquals(200.00, $movements[2]->net_kg); // sisa semua

        $this->assertSame(CageStatus::OUT, $cage->fresh()->status);
    }

    public function test_double_pick_same_pick_is_rejected_idempotently(): void
    {
        $pick = $this->makeCageAndPick();

        (new PartialPickService)->execute($pick, 20, null, $this->user);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('already-picked');

        (new PartialPickService)->execute($pick->fresh(), 20, null, $this->user);
    }

    public function test_dus_aktual_exceeding_available_stock_is_rejected(): void
    {
        $pick = $this->makeCageAndPick();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('invalid-quantity');

        (new PartialPickService)->execute($pick, 999, null, $this->user);
    }

    public function test_partial_without_gross_baru_is_rejected(): void
    {
        $pick = $this->makeCageAndPick();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('invalid-quantity');

        (new PartialPickService)->execute($pick, 5, null, $this->user);
    }
}
