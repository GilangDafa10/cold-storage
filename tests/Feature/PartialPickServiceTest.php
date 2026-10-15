<?php

namespace Tests\Feature;

use App\CageStatus;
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
use App\Models\StockMovement;
use App\Models\User;
use App\Services\PartialPickService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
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
        $cageAsset = CageAsset::create(['kode' => 'CG-TEST-1', 'barcode' => 'CG-TEST-1', 'pallet_type_id' => $palletType->id]);

        $cage = Cage::create(array_merge([
            'cage_asset_id' => $cageAsset->id,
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
        $this->assertSame('CG-TEST-1', $originalCageId);
        $this->assertSame('CG-TEST-1', $originalBarcode);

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
        // Beberapa pengambilan memenuhi baris awal yang sama; tidak menambah
        // kebutuhan order setelah pengambilan dimulai (F-09).
        $pick2 = Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $pick1->outbound_line_id, 'cage_id' => $cage->id, 'dus_rencana' => 5]);

        (new PartialPickService)->execute($pick2, 5, 220, $this->user); // ambil 5 lagi, sisa gross 220 (net 200)

        $pick3 = Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $pick1->outbound_line_id, 'cage_id' => $cage->id, 'dus_rencana' => 10]);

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
        $this->expectExceptionMessage('invalid-weight');

        (new PartialPickService)->execute($pick, 5, null, $this->user);
    }

    public static function invalidRemainingWeights(): array
    {
        $weights = [
            'missing' => [null, 'invalid-weight'],
            'negative' => [-1.0, 'invalid-weight'],
            'zero gross' => [0.0, 'remaining-weight-zero'],
            'below tare' => [10.0, 'remaining-weight-zero'],
            'equal to tare' => [20.0, 'remaining-weight-zero'],
            'rounds to zero net' => [20.004, 'remaining-weight-zero'],
            'unchanged net' => [120.0, 'remaining-weight-not-reduced'],
            'rounds to unchanged net' => [119.999, 'remaining-weight-not-reduced'],
            'audit negative outgoing weight' => [150.0, 'remaining-weight-not-reduced'],
            'positive infinity' => [INF, 'invalid-weight'],
            'negative infinity' => [-INF, 'invalid-weight'],
            'not a number' => [NAN, 'invalid-weight'],
        ];
        $cases = [];
        foreach ([CageStatus::STORED, CageStatus::PARTIAL] as $status) {
            foreach ($weights as $name => [$gross, $error]) {
                $cases[$status->value.' '.$name] = [$status, $gross, $error];
            }
        }

        return $cases;
    }

    #[DataProvider('invalidRemainingWeights')]
    public function test_invalid_partial_weight_preserves_all_transaction_state(CageStatus $status, ?float $gross, string $error): void
    {
        $pick = $this->makeCageAndPick(['gross_kg' => 120, 'net_kg' => 100, 'status' => $status]);
        Pick::create([
            'outbound_id' => $pick->outbound_id,
            'outbound_line_id' => $pick->outbound_line_id,
            'cage_id' => $pick->cage_id,
            'dus_rencana' => 5,
        ]);

        $this->assertWeightRejectionPreservesState($pick, $gross, $error);
    }

    protected function assertWeightRejectionPreservesState(Pick $pick, ?float $gross, string $error): void
    {
        $cageBefore = $pick->cage->fresh()->getAttributes();
        $picksBefore = Pick::orderBy('id')->get()->map->getAttributes()->all();
        $orderBefore = $pick->outboundOrder->fresh()->getAttributes();
        $reservedBefore = $pick->cage->picks()->whereNull('picked_at')->sum('dus_rencana');
        $movementsBefore = StockMovement::orderBy('id')->get()->map->getAttributes()->all();
        $logsBefore = ActivityLog::orderBy('id')->get()->map->getAttributes()->all();
        $rejection = null;

        try {
            (new PartialPickService)->execute($pick, 5, $gross, $this->user);
        } catch (\RuntimeException $exception) {
            $rejection = $exception->getMessage();
        }

        $this->assertSame($error, $rejection);
        $this->assertSame($cageBefore, $pick->cage->fresh()->getAttributes());
        $this->assertSame($picksBefore, Pick::orderBy('id')->get()->map->getAttributes()->all());
        $this->assertSame($orderBefore, $pick->outboundOrder->fresh()->getAttributes());
        $this->assertSame($reservedBefore, $pick->cage->picks()->whereNull('picked_at')->sum('dus_rencana'));
        $this->assertSame($movementsBefore, StockMovement::orderBy('id')->get()->map->getAttributes()->all());
        $this->assertSame($logsBefore, ActivityLog::orderBy('id')->get()->map->getAttributes()->all());
        $this->assertNull($pick->fresh()->picked_at);
    }

    public static function validRemainingWeights(): array
    {
        return [
            'minimum remaining net' => [20.01, 0.01, 99.99],
            'normal weight' => [70.0, 50.0, 50.0],
            'minimum outgoing net' => [119.99, 99.99, 0.01],
            'rounds up to minimum net' => [20.006, 0.01, 99.99],
            'rounds below old net' => [119.994, 99.99, 0.01],
        ];
    }

    #[DataProvider('validRemainingWeights')]
    public function test_valid_partial_weight_keeps_existing_formula_and_cage_identity(float $gross, float $netSisa, float $netKeluar): void
    {
        $pick = $this->makeCageAndPick(['gross_kg' => 120, 'net_kg' => 100]);
        $before = $pick->cage;
        $result = (new PartialPickService)->execute($pick, 5, $gross, $this->user);
        $after = $before->fresh();

        $this->assertEquals($netSisa, $after->net_kg);
        $this->assertEquals($netSisa, $result->net_kg_sisa);
        $this->assertEquals($netKeluar, $result->net_kg_keluar);
        $this->assertSame(15, $after->jumlah_dus_sisa);
        $this->assertSame(CageStatus::PARTIAL, $after->status);
        foreach (['cage_asset_id', 'tgl_masuk', 'tare_kg', 'location_id'] as $attribute) {
            $this->assertEquals($before->$attribute, $after->$attribute);
        }
        $this->assertSame('CG-TEST-1', $after->cage_id);
        $this->assertSame('CG-TEST-1', $after->barcode);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseHas('stock_movements', ['ref_id' => $pick->id, 'tipe' => 'OUT', 'net_kg' => $netKeluar]);
    }

    public function test_partial_weight_uses_saved_manual_tare_not_master_default(): void
    {
        $pick = $this->makeCageAndPick(['gross_kg' => 130, 'tare_kg' => 30, 'net_kg' => 100]);
        $this->assertEquals(20, $pick->cage->palletType->tare_kg);

        $result = (new PartialPickService)->execute($pick, 5, 80, $this->user);

        $this->assertEquals(50, $result->net_kg_sisa);
        $this->assertEquals(50, $result->net_kg_keluar);
        $this->assertEquals(30, $pick->cage->fresh()->tare_kg);
    }

    public function test_partial_weight_validates_current_locked_weight_not_loaded_snapshot(): void
    {
        $pick = $this->makeCageAndPick(['gross_kg' => 120, 'net_kg' => 100]);
        $pick->load('cage');
        Cage::whereKey($pick->cage_id)->update(['gross_kg' => 100, 'net_kg' => 80]);
        $this->assertEquals(100, $pick->cage->net_kg);

        $this->assertWeightRejectionPreservesState($pick, 110, 'remaining-weight-not-reduced');
    }

    public function test_next_partial_pick_cannot_increase_weight_back_towards_inbound_weight(): void
    {
        $first = $this->makeCageAndPick(['gross_kg' => 120, 'net_kg' => 100]);
        (new PartialPickService)->execute($first, 5, 70, $this->user);
        $next = Pick::create([
            'outbound_id' => $first->outbound_id,
            'outbound_line_id' => $first->outbound_line_id,
            'cage_id' => $first->cage_id,
            'dus_rencana' => 5,
        ]);

        $this->assertWeightRejectionPreservesState($next, 80, 'remaining-weight-not-reduced');
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public static function nonNormalPickCases(): array
    {
        $cases = [];

        foreach (['Hold', 'Damaged'] as $stockStatus) {
            foreach ([CageStatus::STORED, CageStatus::PARTIAL] as $status) {
                $cases["{$stockStatus} {$status->value} full"] = [$stockStatus, $status, 20, null];
                $cases["{$stockStatus} {$status->value} partial"] = [$stockStatus, $status, 12, 190.0];
            }
        }

        return $cases;
    }

    #[DataProvider('nonNormalPickCases')]
    public function test_current_non_normal_stock_rejects_stale_pick_without_any_transaction_changes(string $stockStatus, CageStatus $status, int $dusAktual, ?float $grossSisa): void
    {
        $pick = $this->makeCageAndPick(['status' => $status]);
        $pick->load(['cage.cageAsset', 'outboundOrder']);
        $this->assertSame('Normal', $pick->cage->stock_status);

        // Simulasikan QC mengubah status setelah layar/relasi pick dimuat.
        Cage::whereKey($pick->cage_id)->update(['stock_status' => $stockStatus]);
        $this->assertSame('Normal', $pick->cage->stock_status, 'Objek lama sengaja tetap memuat status sebelum perubahan QC');

        $cageBefore = $pick->cage->fresh()->getAttributes();
        $pickBefore = $pick->fresh()->getAttributes();
        $orderBefore = $pick->outboundOrder->fresh()->getAttributes();
        $allocatedBefore = $pick->cage->picks()->whereNull('picked_at')->sum('dus_rencana');
        $movementCount = StockMovement::count();
        $logCount = ActivityLog::count();

        $rejection = null;
        try {
            (new PartialPickService)->execute($pick, $dusAktual, $grossSisa, $this->user);
        } catch (\RuntimeException $exception) {
            $rejection = $exception->getMessage();
        }

        $this->assertSame('stock-not-pickable', $rejection, 'Pengambilan stok Hold/Damaged harus ditolak');
        $this->assertSame($cageBefore, $pick->cage->fresh()->getAttributes());
        $this->assertSame($pickBefore, $pick->fresh()->getAttributes());
        $this->assertSame($orderBefore, $pick->outboundOrder->fresh()->getAttributes());
        $this->assertSame($allocatedBefore, $pick->cage->picks()->whereNull('picked_at')->sum('dus_rencana'));
        $this->assertSame($movementCount, StockMovement::count());
        $this->assertSame($logCount, ActivityLog::count());
        $this->assertDatabaseHas('picks', ['id' => $pick->id, 'picked_at' => null, 'dus_rencana' => 20]);
    }
}
