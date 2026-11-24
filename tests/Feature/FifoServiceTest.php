<?php

namespace Tests\Feature;

use App\CageStatus;
use App\FifoMode;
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
use App\Services\FifoGroupingService;
use App\Services\FifoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FifoServiceTest extends TestCase
{
    use RefreshDatabase;

    protected Customer $customer;

    protected Product $product;

    protected PalletType $palletType;

    protected InboundOrder $inbound;

    protected function setUp(): void
    {
        parent::setUp();
        // These fixtures exercise normal FIFO with stacks placed in October 2026.
        $this->travelTo(now()->setDate(2026, 10, 20)->startOfDay());

        $this->customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus', 'berat_per_dus' => 20]);
        $this->palletType = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $this->inbound = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now()]);
    }

    protected function makeCage(array $overrides = []): Cage
    {
        static $seq = 0;
        $seq++;

        $kode = $overrides['cage_id'] ?? "CG-TEST-{$seq}";
        $barcode = $overrides['barcode'] ?? $kode;
        unset($overrides['cage_id'], $overrides['barcode']);

        $cageAsset = CageAsset::create(['kode' => $kode, 'barcode' => $barcode, 'pallet_type_id' => $this->palletType->id]);
        $location = Location::create([
            'kode' => "TEST-L{$seq}",
            'chamber' => 'TEST',
            'level' => (string) $seq,
        ]);

        return Cage::create(array_merge([
            'cage_asset_id' => $cageAsset->id,
            'inbound_id' => $this->inbound->id,
            'product_id' => $this->product->id,
            'customer_id' => $this->customer->id,
            'jumlah_dus_awal' => 20,
            'jumlah_dus_sisa' => 20,
            'pallet_type_id' => $this->palletType->id,
            'gross_kg' => 420,
            'tare_kg' => 20,
            'net_kg' => 400,
            'lot_no' => 'LOT1',
            'status' => CageStatus::STORED->value,
            'tgl_masuk' => now()->subDays(5),
            'location_id' => $location->id,
            'placed_at' => now(),
        ], $overrides));
    }

    public function test_picks_oldest_cage_first(): void
    {
        $old = $this->makeCage(['cage_id' => 'CG-OLD', 'barcode' => 'CG-OLD', 'tgl_masuk' => now()->subDays(10)]);
        $new = $this->makeCage(['cage_id' => 'CG-NEW', 'barcode' => 'CG-NEW', 'tgl_masuk' => now()->subDays(1)]);

        $cages = (new FifoService)->availableCagesFifoOrder($this->customer->id, $this->product->id);

        $this->assertSame($old->id, $cages->first()->id);
        $this->assertSame($new->id, $cages->last()->id);
    }

    public function test_partial_cage_cannot_jump_over_an_older_group(): void
    {
        $olderStored = $this->makeCage(['cage_id' => 'CG-OLD', 'barcode' => 'CG-OLD', 'tgl_masuk' => now()->subDays(20)]);
        // Cage PARTIAL berasal dari kelompok yang lebih baru. Statusnya
        // tidak boleh membuatnya melompati kelompok lama.
        $partial = $this->makeCage([
            'cage_id' => 'CG-PARTIAL',
            'barcode' => 'CG-PARTIAL',
            'status' => CageStatus::PARTIAL->value,
            'jumlah_dus_sisa' => 5,
            'tgl_masuk' => now()->subDays(3),
        ]);

        $cages = (new FifoService)->availableCagesFifoOrder($this->customer->id, $this->product->id);

        $this->assertSame($olderStored->id, $cages->first()->id);
        $this->assertSame($partial->id, $cages->last()->id);
    }

    public function test_different_customer_or_product_does_not_interfere(): void
    {
        $mine = $this->makeCage(['cage_id' => 'CG-MINE', 'barcode' => 'CG-MINE']);

        $otherCustomer = Customer::create(['kode' => 'CUST2', 'nama' => 'PT Lain']);
        $otherCustAsset = CageAsset::create(['kode' => 'CG-OTHER-CUST', 'barcode' => 'CG-OTHER-CUST', 'pallet_type_id' => $this->palletType->id]);
        Cage::create([
            'cage_asset_id' => $otherCustAsset->id,
            'inbound_id' => $this->inbound->id,
            'product_id' => $this->product->id,
            'customer_id' => $otherCustomer->id,
            'jumlah_dus_awal' => 20,
            'jumlah_dus_sisa' => 20,
            'pallet_type_id' => $this->palletType->id,
            'gross_kg' => 420,
            'tare_kg' => 20,
            'net_kg' => 400,
            'lot_no' => 'LOT1',
            'status' => CageStatus::STORED->value,
            'tgl_masuk' => now()->subDays(100),
        ]);

        $otherProduct = Product::create(['customer_id' => $this->customer->id, 'kode' => 'SKU2', 'deskripsi' => 'Produk Lain', 'uom' => 'dus']);
        $otherProductAsset = CageAsset::create(['kode' => 'CG-OTHER-PRODUCT', 'barcode' => 'CG-OTHER-PRODUCT', 'pallet_type_id' => $this->palletType->id]);
        Cage::create([
            'cage_asset_id' => $otherProductAsset->id,
            'inbound_id' => $this->inbound->id,
            'product_id' => $otherProduct->id,
            'customer_id' => $this->customer->id,
            'jumlah_dus_awal' => 20,
            'jumlah_dus_sisa' => 20,
            'pallet_type_id' => $this->palletType->id,
            'gross_kg' => 420,
            'tare_kg' => 20,
            'net_kg' => 400,
            'lot_no' => 'LOT1',
            'status' => CageStatus::STORED->value,
            'tgl_masuk' => now()->subDays(100),
        ]);

        $cages = (new FifoService)->availableCagesFifoOrder($this->customer->id, $this->product->id);

        $this->assertCount(1, $cages);
        $this->assertSame($mine->id, $cages->first()->id);
    }

    public function test_target_dus_conversion_from_kg_and_ton_rounds_up(): void
    {
        $service = new FifoService;

        // berat_per_dus = 20kg.
        $this->assertSame(3, $service->targetDus($this->product, 50, 'kg')); // 2.5 -> ceil 3
        $this->assertSame(1, $service->targetDus($this->product, 20, 'kg')); // pas 1
        $this->assertSame(50, $service->targetDus($this->product, 1, 'ton')); // 1000/20
        $this->assertSame(10, $service->targetDus($this->product, 10, 'dus'));
    }

    public function test_generate_pick_list_allocates_across_multiple_cages_when_one_is_not_enough(): void
    {
        $cage1 = $this->makeCage(['cage_id' => 'CG-1', 'barcode' => 'CG-1', 'jumlah_dus_sisa' => 5, 'tgl_masuk' => now()->subDays(10)]);
        $cage2 = $this->makeCage(['cage_id' => 'CG-2', 'barcode' => 'CG-2', 'jumlah_dus_sisa' => 20, 'tgl_masuk' => now()->subDays(5)]);

        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now()]);
        OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $this->product->id, 'qty_diminta' => 12, 'uom' => 'dus']);

        $result = (new FifoService)->generatePickList($order->fresh());

        $this->assertSame(12, $result['lines'][0]['allocated_dus']);
        $this->assertSame(0, $result['lines'][0]['shortage_dus']);

        $picks = Pick::where('outbound_id', $order->id)->orderBy('cage_id')->get();
        $this->assertCount(2, $picks);
        $this->assertSame(5, $picks->firstWhere('cage_id', $cage1->id)->dus_rencana);
        $this->assertSame(7, $picks->firstWhere('cage_id', $cage2->id)->dus_rencana);
    }

    public function test_generate_pick_list_reports_shortage_when_stock_insufficient(): void
    {
        $this->makeCage(['jumlah_dus_sisa' => 3]);

        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now()]);
        OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $this->product->id, 'qty_diminta' => 10, 'uom' => 'dus']);

        $result = (new FifoService)->generatePickList($order->fresh());

        $this->assertSame(3, $result['lines'][0]['allocated_dus']);
        $this->assertSame(7, $result['lines'][0]['shortage_dus']);
        $this->assertSame(1, Pick::where('outbound_id', $order->id)->count());
    }

    public function test_regenerating_pick_list_keeps_already_picked_rows(): void
    {
        $cage = $this->makeCage(['jumlah_dus_sisa' => 20]);

        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now()]);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $this->product->id, 'qty_diminta' => 5, 'uom' => 'dus']);
        // Seluruh kebutuhan sudah ditetapkan sebelum pengambilan (F-09).
        OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $this->product->id, 'qty_diminta' => 3, 'uom' => 'dus']);

        (new FifoService)->generatePickList($order->fresh());
        $existingPick = Pick::where('outbound_id', $order->id)->firstOrFail();
        $existingPick->update(['dus_aktual' => 5, 'net_kg_keluar' => 100, 'picked_at' => now()]);

        // Generate ulang kebutuhan tersisa -- pick terkonfirmasi tidak hilang.
        (new FifoService)->generatePickList($order->fresh());

        $this->assertDatabaseHas('picks', ['id' => $existingPick->id, 'dus_aktual' => 5]);
        $this->assertSame(2, Pick::where('outbound_id', $order->id)->count());
    }

    /**
     * Revisi lanjutan #3 (2026-09-23, acceptance checklist §18): cage
     * yang sudah lewat expiry TIDAK BOLEH terpilih otomatis -- hanya
     * lewat override manual (App\Filament\Pages\PickList action
     * `override`, tidak disentuh service ini SENGAJA, tetap
     * mengizinkan pilih cage manapun termasuk yang expired).
     */
    public function test_expired_cage_is_excluded_from_available_cages(): void
    {
        $expired = $this->makeCage(['expiry_date' => now()->subDay()]);
        $valid = $this->makeCage(['expiry_date' => now()->addDays(10)]);

        $cages = (new FifoService)->availableCagesFifoOrder($this->customer->id, $this->product->id);

        $this->assertCount(1, $cages);
        $this->assertSame($valid->id, $cages->first()->id);
    }

    public function test_cage_expiring_today_is_still_eligible(): void
    {
        // "Sudah lewat" = expiry_date < hari ini -- cage yang expire
        // TEPAT hari ini masih boleh keluar (masih berlaku sepanjang
        // hari itu), belum "sudah lewat".
        $expiresToday = $this->makeCage(['expiry_date' => today()]);

        $cages = (new FifoService)->availableCagesFifoOrder($this->customer->id, $this->product->id);

        $this->assertCount(1, $cages);
        $this->assertSame($expiresToday->id, $cages->first()->id);
    }

    public function test_cage_without_expiry_date_is_still_eligible(): void
    {
        // expiry_date opsional saat Penimbangan -- NULL dianggap "tidak
        // pernah expired", bukan dikecualikan.
        $noExpiry = $this->makeCage(['expiry_date' => null]);

        $cages = (new FifoService)->availableCagesFifoOrder($this->customer->id, $this->product->id);

        $this->assertCount(1, $cages);
        $this->assertSame($noExpiry->id, $cages->first()->id);
    }

    public function test_generate_pick_list_reports_shortage_when_only_available_cage_is_expired(): void
    {
        // Bukti end-to-end: expired cage TIDAK diam-diam tetap dipilih
        // walau itu satu-satunya stock yang ada -- shortage dilaporkan
        // lewat mekanisme yang sudah ada, bukan silently allocated.
        $this->makeCage(['expiry_date' => now()->subDay(), 'jumlah_dus_sisa' => 20]);

        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now()]);
        OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $this->product->id, 'qty_diminta' => 10, 'uom' => 'dus']);

        $result = (new FifoService)->generatePickList($order->fresh());

        $this->assertSame(0, $result['lines'][0]['allocated_dus']);
        $this->assertSame(10, $result['lines'][0]['shortage_dus']);
        $this->assertSame(0, Pick::where('outbound_id', $order->id)->count());
    }

    /**
     * Revisi lanjutan #2 (2026-09-23): kalau ada cage LAIN (customer+SKU
     * sama) dengan expiry lebih dekat dari yang FIFO pilih, PickList
     * perlu tahu supaya bisa tampilkan peringatan kuning.
     */
    public function test_nearest_expiry_alternative_finds_cage_with_closer_expiry(): void
    {
        $selected = $this->makeCage(['expiry_date' => now()->addDays(30), 'tgl_masuk' => now()->subDays(10)]);
        $closer = $this->makeCage(['expiry_date' => now()->addDays(5), 'tgl_masuk' => now()->subDays(1)]);

        $alternative = (new FifoService)->nearestExpiryAlternative($selected, $this->customer->id, $this->product->id);

        $this->assertNotNull($alternative);
        $this->assertSame($closer->id, $alternative->id);
    }

    public function test_nearest_expiry_alternative_returns_null_when_selected_already_has_nearest_expiry(): void
    {
        $selected = $this->makeCage(['expiry_date' => now()->addDays(5)]);
        $this->makeCage(['expiry_date' => now()->addDays(30)]);

        $alternative = (new FifoService)->nearestExpiryAlternative($selected, $this->customer->id, $this->product->id);

        $this->assertNull($alternative);
    }

    public function test_nearest_expiry_alternative_returns_null_when_selected_cage_has_no_expiry_date(): void
    {
        // Tanpa expiry_date di cage yang dipilih, tidak ada dasar
        // objektif buat bilang cage lain "lebih dekat" -- bukan berarti
        // cage lain itu tidak relevan, datanya saja tidak lengkap untuk
        // dibandingkan (jangan tebak).
        $selected = $this->makeCage(['expiry_date' => null]);
        $this->makeCage(['expiry_date' => now()->addDays(5)]);

        $alternative = (new FifoService)->nearestExpiryAlternative($selected, $this->customer->id, $this->product->id);

        $this->assertNull($alternative);
    }

    public function test_nearest_expiry_alternative_ignores_expired_candidates(): void
    {
        // Cage lain yang "lebih dekat" expiry-nya TAPI sudah expired
        // sendiri -- itu tanggung jawab item #3 (sudah otomatis tidak
        // pernah terpilih), bukan sesuatu yang perlu ditawarkan sebagai
        // "alternatif" di sini.
        $selected = $this->makeCage(['expiry_date' => now()->addDays(30)]);
        $this->makeCage(['expiry_date' => now()->subDay()]);

        $alternative = (new FifoService)->nearestExpiryAlternative($selected, $this->customer->id, $this->product->id);

        $this->assertNull($alternative);
    }

    /**
     * Revisi lanjutan #4 (2026-09-23, acceptance checklist §18): opsi
     * FEFO per customer harus eksplisit dipilih; default baru memakai
     * kelompok minggu kalender.
     */
    public function test_fefo_mode_orders_by_nearest_expiry_instead_of_tgl_masuk(): void
    {
        $this->customer->update(['fifo_mode' => 'fefo']);

        // FIFO akan pilih ini duluan (tgl_masuk lebih tua) -- TAPI
        // expiry-nya jauh, jadi di mode FEFO harusnya JADI TERAKHIR.
        $olderButFarExpiry = $this->makeCage(['tgl_masuk' => now()->subDays(20), 'expiry_date' => now()->addDays(60)]);
        $newerButNearExpiry = $this->makeCage(['tgl_masuk' => now()->subDays(1), 'expiry_date' => now()->addDays(5)]);

        $cages = (new FifoService)->availableCagesFifoOrder($this->customer->id, $this->product->id);

        $this->assertSame($newerButNearExpiry->id, $cages->first()->id, 'FEFO harus pilih expiry TERDEKAT, bukan tgl_masuk tertua');
        $this->assertSame($olderButFarExpiry->id, $cages->last()->id);
    }

    public function test_default_fifo_mode_is_unaffected_by_expiry_date(): void
    {
        // Customer tidak di-set FEFO. Kedua cage berada di minggu yang
        // berbeda, sehingga kelompok minggu lama tetap dipilih dahulu.
        $older = $this->makeCage(['tgl_masuk' => now()->subDays(20), 'expiry_date' => now()->addDays(60)]);
        $newerButNearExpiry = $this->makeCage(['tgl_masuk' => now()->subDays(1), 'expiry_date' => now()->addDays(5)]);

        $cages = (new FifoService)->availableCagesFifoOrder($this->customer->id, $this->product->id);

        $this->assertSame($older->id, $cages->first()->id);
        $this->assertSame($newerButNearExpiry->id, $cages->last()->id);
    }

    public function test_fefo_mode_does_not_allow_partial_cage_to_jump_nearer_expiry_group(): void
    {
        $this->customer->update(['fifo_mode' => 'fefo']);

        // PARTIAL hanya pemecah seri di dalam kelompok expiry yang sama;
        // expiry yang lebih dekat tetap merupakan kelompok pertama.
        $partial = $this->makeCage(['status' => CageStatus::PARTIAL->value, 'jumlah_dus_sisa' => 5, 'expiry_date' => now()->addDays(60)]);
        $nearer = $this->makeCage(['expiry_date' => now()->addDays(3)]);

        $cages = (new FifoService)->availableCagesFifoOrder($this->customer->id, $this->product->id);

        $this->assertSame($nearer->id, $cages->first()->id);
        $this->assertSame($partial->id, $cages->last()->id);
    }

    public function test_fefo_mode_sorts_cage_without_expiry_date_last(): void
    {
        $this->customer->update(['fifo_mode' => 'fefo']);

        $noExpiry = $this->makeCage(['expiry_date' => null, 'tgl_masuk' => now()->subDays(30)]);
        $withExpiry = $this->makeCage(['expiry_date' => now()->addDays(60), 'tgl_masuk' => now()->subDay()]);

        $cages = (new FifoService)->availableCagesFifoOrder($this->customer->id, $this->product->id);

        $this->assertSame($withExpiry->id, $cages->first()->id, 'cage TANPA expiry harus di belakang, walau tgl_masuk-nya jauh lebih tua');
        $this->assertSame($noExpiry->id, $cages->last()->id);
    }

    public function test_fefo_mode_still_excludes_expired_cages(): void
    {
        $this->customer->update(['fifo_mode' => 'fefo']);

        $expired = $this->makeCage(['expiry_date' => now()->subDay()]);
        $valid = $this->makeCage(['expiry_date' => now()->addDays(10)]);

        $cages = (new FifoService)->availableCagesFifoOrder($this->customer->id, $this->product->id);

        $this->assertCount(1, $cages);
        $this->assertSame($valid->id, $cages->first()->id);
    }

    public function test_product_override_takes_priority_over_customer_setting(): void
    {
        $this->customer->update(['fifo_mode' => FifoMode::CALENDAR_WEEK]);
        $grouping = app(FifoGroupingService::class);

        $this->assertSame(FifoMode::CALENDAR_WEEK, $grouping->effectiveMode($this->customer->fresh(), $this->product->fresh()));

        $this->product->update(['fifo_mode' => FifoMode::STRICT]);

        $this->assertSame(FifoMode::STRICT, $grouping->effectiveMode($this->customer->fresh(), $this->product->fresh()));
    }

    public function test_calendar_week_groups_monday_through_sunday(): void
    {
        $grouping = app(FifoGroupingService::class);
        $sunday = $this->makeCage(['tgl_masuk' => '2026-10-11']);
        $monday = $this->makeCage(['tgl_masuk' => '2026-10-12']);

        $sundayGroup = $grouping->metadata($sunday, FifoMode::CALENDAR_WEEK);
        $mondayGroup = $grouping->metadata($monday, FifoMode::CALENDAR_WEEK);

        $this->assertSame('week:2026-41', $sundayGroup['key']);
        $this->assertSame('Minggu 41, 5–11 Oktober 2026', $sundayGroup['label']);
        $this->assertSame('week:2026-42', $mondayGroup['key']);
        $this->assertSame('Minggu 42, 12–18 Oktober 2026', $mondayGroup['label']);
    }

    public function test_latest_placed_cage_is_first_inside_the_same_group(): void
    {
        $location = Location::create(['kode' => 'STACK-L1', 'chamber' => 'STACK', 'level' => '1']);
        $olderPlacement = $this->makeCage([
            'tgl_masuk' => '2026-10-13',
            'placed_at' => '2026-10-13 09:00:00',
            'status' => CageStatus::PARTIAL,
            'location_id' => $location->id,
        ]);
        $latestPlacement = $this->makeCage([
            'tgl_masuk' => '2026-10-14',
            'placed_at' => '2026-10-14 15:00:00',
            'status' => CageStatus::STORED,
            'location_id' => $location->id,
        ]);

        $cages = (new FifoService)->availableCagesFifoOrder($this->customer->id, $this->product->id);

        $this->assertSame($latestPlacement->id, $cages->first()->id);
        $this->assertSame($olderPlacement->id, $cages->last()->id);
    }

    public function test_group_keys_for_strict_inbound_and_month_modes_are_stable(): void
    {
        $cage = $this->makeCage(['tgl_masuk' => '2026-10-13']);
        $grouping = app(FifoGroupingService::class);

        $this->assertSame('date:2026-10-13', $grouping->metadata($cage, FifoMode::STRICT)['key']);
        $this->assertSame('inbound:'.$this->inbound->id, $grouping->metadata($cage, FifoMode::INBOUND_ORDER)['key']);
        $this->assertSame($this->inbound->no, $grouping->metadata($cage, FifoMode::INBOUND_ORDER)['label']);
        $this->assertSame('month:2026-10', $grouping->metadata($cage, FifoMode::CALENDAR_MONTH)['key']);
        $this->assertSame('Oktober 2026', $grouping->metadata($cage, FifoMode::CALENDAR_MONTH)['label']);
    }

    public function test_generated_pick_stores_fifo_group_snapshot(): void
    {
        $this->makeCage(['tgl_masuk' => '2026-10-13', 'jumlah_dus_sisa' => 20]);
        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => '2026-10-13']);
        OutboundLine::create([
            'outbound_id' => $order->id,
            'product_id' => $this->product->id,
            'qty_diminta' => 5,
            'uom' => 'dus',
        ]);

        (new FifoService)->generatePickList($order);
        $pick = Pick::where('outbound_id', $order->id)->firstOrFail();

        $this->assertSame(FifoMode::ARRIVAL_WINDOW->value, $pick->fifo_mode_snapshot);
        $this->assertSame('arrival:2026-10-13:7', $pick->fifo_group_key);
        $this->assertSame('Kedatangan 13 Oktober 2026 – 19 Oktober 2026', $pick->fifo_group_label);
    }

    public function test_oldest_group_blocked_by_newer_cage_does_not_select_newer_group(): void
    {
        $location = Location::create(['kode' => 'BLOCK-L1', 'chamber' => 'BLOCK', 'level' => '1']);
        $old = $this->makeCage([
            'tgl_masuk' => '2026-09-28',
            'placed_at' => '2026-10-01 08:00:00',
            'location_id' => $location->id,
        ]);
        $new = $this->makeCage([
            'tgl_masuk' => '2026-10-13',
            'placed_at' => '2026-10-13 08:00:00',
            'location_id' => $location->id,
        ]);

        $plan = (new FifoService)->pickPlan($this->customer->id, $this->product->id);

        $this->assertCount(0, $plan['cages']);
        $this->assertSame('arrival:2026-09-28:7', $plan['blocked']['group_key']);
        $this->assertSame([$old->id], $plan['blocked']['cage_ids']);
        $this->assertNotContains($new->id, $plan['blocked']['cage_ids']);
    }

    public function test_accessible_old_cage_at_another_location_is_selected_before_blocking_warning(): void
    {
        $blockedLocation = Location::create(['kode' => 'B-L1', 'chamber' => 'B', 'level' => '1']);
        $oldBlocked = $this->makeCage([
            'tgl_masuk' => '2026-09-28',
            'placed_at' => '2026-10-01 08:00:00',
            'location_id' => $blockedLocation->id,
        ]);
        $this->makeCage([
            'tgl_masuk' => '2026-10-13',
            'placed_at' => '2026-10-13 08:00:00',
            'location_id' => $blockedLocation->id,
        ]);
        $oldAccessible = $this->makeCage([
            'tgl_masuk' => '2026-09-29',
            'jumlah_dus_sisa' => 5,
            'placed_at' => '2026-10-02 08:00:00',
        ]);

        $plan = (new FifoService)->pickPlan($this->customer->id, $this->product->id);

        $this->assertSame([$oldAccessible->id], $plan['cages']->pluck('id')->all());
        $this->assertSame([$oldBlocked->id], $plan['blocked']['cage_ids']);
    }

    public function test_stack_is_simulated_top_to_bottom_inside_the_same_group(): void
    {
        $location = Location::create(['kode' => 'SIM-L1', 'chamber' => 'SIM', 'level' => '1']);
        $bottom = $this->makeCage([
            'tgl_masuk' => '2026-10-13',
            'placed_at' => '2026-10-13 08:00:00',
            'location_id' => $location->id,
        ]);
        $top = $this->makeCage([
            'tgl_masuk' => '2026-10-14',
            'placed_at' => '2026-10-14 08:00:00',
            'location_id' => $location->id,
        ]);

        $plan = (new FifoService)->pickPlan($this->customer->id, $this->product->id);

        $this->assertSame([$top->id, $bottom->id], $plan['cages']->pluck('id')->all());
        $this->assertStringContainsString('paling atas', $plan['reasons'][$top->id]);
        $this->assertStringContainsString('setelah cage sebelumnya', $plan['reasons'][$bottom->id]);
        $this->assertNull($plan['blocked']);
    }

    public function test_calendar_week_uses_iso_week_year_across_new_year(): void
    {
        $grouping = app(FifoGroupingService::class);
        $lastSunday = $this->makeCage(['tgl_masuk' => '2021-01-03']);
        $firstMonday = $this->makeCage(['tgl_masuk' => '2021-01-04']);

        $this->assertSame('week:2020-53', $grouping->metadata($lastSunday, FifoMode::CALENDAR_WEEK)['key']);
        $this->assertSame('week:2021-01', $grouping->metadata($firstMonday, FifoMode::CALENDAR_WEEK)['key']);
    }

    public function test_partially_accessible_old_group_allocates_top_cage_then_stops_with_warning(): void
    {
        $blockedLocation = Location::create(['kode' => 'PART-L1', 'chamber' => 'PART', 'level' => '1']);
        $this->makeCage([
            'tgl_masuk' => '2026-09-28',
            'placed_at' => '2026-10-01 08:00:00',
            'location_id' => $blockedLocation->id,
        ]);
        $newerBlocker = $this->makeCage([
            'tgl_masuk' => '2026-10-13',
            'placed_at' => '2026-10-13 08:00:00',
            'location_id' => $blockedLocation->id,
        ]);
        $accessible = $this->makeCage([
            'tgl_masuk' => '2026-09-29',
            'jumlah_dus_sisa' => 5,
        ]);
        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => '2026-10-13']);
        OutboundLine::create([
            'outbound_id' => $order->id,
            'product_id' => $this->product->id,
            'qty_diminta' => 10,
            'uom' => 'dus',
        ]);

        $result = (new FifoService)->generatePickList($order);

        $this->assertSame(5, $result['lines'][0]['allocated_dus']);
        $this->assertSame(5, $result['lines'][0]['shortage_dus']);
        $this->assertNotNull($result['lines'][0]['fifo_warning']);
        $this->assertSame([$accessible->id], Pick::where('outbound_id', $order->id)->pluck('cage_id')->all());
        $this->assertNotSame($newerBlocker->id, Pick::where('outbound_id', $order->id)->value('cage_id'));
    }

    public function test_newer_group_is_used_after_old_group_is_fully_allocated(): void
    {
        $old = $this->makeCage(['tgl_masuk' => '2026-09-28', 'jumlah_dus_sisa' => 5]);
        $new = $this->makeCage(['tgl_masuk' => '2026-10-13', 'jumlah_dus_sisa' => 20]);
        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => '2026-10-13']);
        OutboundLine::create([
            'outbound_id' => $order->id,
            'product_id' => $this->product->id,
            'qty_diminta' => 10,
            'uom' => 'dus',
        ]);

        $result = (new FifoService)->generatePickList($order);

        $this->assertSame(0, $result['lines'][0]['shortage_dus']);
        $this->assertNull($result['lines'][0]['fifo_warning']);
        $this->assertSame([$old->id, $new->id], Pick::where('outbound_id', $order->id)->orderBy('id')->pluck('cage_id')->all());
    }

    public function test_natural_location_order_breaks_tie_between_accessible_cages(): void
    {
        $locationTen = Location::create(['kode' => '10K-L1', 'chamber' => '10K', 'level' => '1']);
        $locationFour = Location::create(['kode' => '4K-L1', 'chamber' => '4K', 'level' => '1']);
        $atTen = $this->makeCage(['tgl_masuk' => '2026-10-13', 'location_id' => $locationTen->id]);
        $atFour = $this->makeCage(['tgl_masuk' => '2026-10-13', 'location_id' => $locationFour->id]);

        $plan = (new FifoService)->pickPlan($this->customer->id, $this->product->id);

        $this->assertSame([$atFour->id, $atTen->id], $plan['cages']->pluck('id')->all());
    }

    public function test_latest_id_is_top_fallback_when_stack_has_no_placed_at(): void
    {
        $location = Location::create(['kode' => 'LEGACY-L1', 'chamber' => 'LEGACY', 'level' => '1']);
        $bottom = $this->makeCage([
            'tgl_masuk' => '2026-10-13',
            'location_id' => $location->id,
            'placed_at' => null,
        ]);
        $top = $this->makeCage([
            'tgl_masuk' => '2026-10-13',
            'location_id' => $location->id,
            'placed_at' => null,
        ]);

        $plan = (new FifoService)->pickPlan($this->customer->id, $this->product->id);

        $this->assertSame([$top->id, $bottom->id], $plan['cages']->pluck('id')->all());
    }

    public function test_cage_without_location_is_blocked_from_automatic_pick(): void
    {
        $cage = $this->makeCage(['location_id' => null]);

        $plan = (new FifoService)->pickPlan($this->customer->id, $this->product->id);

        $this->assertCount(0, $plan['cages']);
        $this->assertSame([$cage->id], $plan['blocked']['cage_ids']);
    }

    public function test_cage_in_blocked_location_is_not_selected_but_still_locks_its_group(): void
    {
        $location = Location::create([
            'kode' => 'BROKEN-L1',
            'chamber' => 'BROKEN',
            'level' => '1',
            'status' => 'blocked',
        ]);
        $old = $this->makeCage([
            'tgl_masuk' => '2026-09-28',
            'location_id' => $location->id,
        ]);
        $new = $this->makeCage(['tgl_masuk' => '2026-10-13']);

        $plan = (new FifoService)->pickPlan($this->customer->id, $this->product->id);

        $this->assertCount(0, $plan['cages']);
        $this->assertSame([$old->id], $plan['blocked']['cage_ids']);
        $this->assertNotContains($new->id, $plan['blocked']['cage_ids']);
    }

    public static function nonNormalStockCases(): array
    {
        return [
            'Hold STORED' => ['Hold', CageStatus::STORED],
            'Hold PARTIAL' => ['Hold', CageStatus::PARTIAL],
            'Damaged STORED' => ['Damaged', CageStatus::STORED],
            'Damaged PARTIAL' => ['Damaged', CageStatus::PARTIAL],
        ];
    }

    #[DataProvider('nonNormalStockCases')]
    public function test_non_normal_stock_is_excluded_from_candidates_and_generated_picks(string $stockStatus, CageStatus $status): void
    {
        $excluded = $this->makeCage([
            'stock_status' => $stockStatus,
            'status' => $status,
            'tgl_masuk' => now()->subDays(20),
        ]);
        $normal = $this->makeCage(['stock_status' => 'Normal']);
        $service = new FifoService;

        $this->assertSame([$normal->id], $service->availableCagesFifoOrder($this->customer->id, $this->product->id)->pluck('id')->all());

        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now()]);
        OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $this->product->id, 'qty_diminta' => 25, 'uom' => 'dus']);

        $result = $service->generatePickList($order);

        $this->assertSame(20, $result['lines'][0]['allocated_dus']);
        $this->assertSame(5, $result['lines'][0]['shortage_dus']);
        $this->assertSame([$normal->id], $order->picks()->pluck('cage_id')->all());
        $this->assertDatabaseMissing('picks', ['cage_id' => $excluded->id]);
    }

    #[DataProvider('nonNormalStockCases')]
    public function test_nearest_expiry_alternative_excludes_non_normal_stock(string $stockStatus, CageStatus $status): void
    {
        $selected = $this->makeCage(['expiry_date' => today()->addDays(30)]);
        $this->makeCage([
            'stock_status' => $stockStatus,
            'status' => $status,
            'expiry_date' => today()->addDay(),
        ]);
        $normalAlternative = $this->makeCage(['expiry_date' => today()->addDays(5)]);

        $alternative = (new FifoService)->nearestExpiryAlternative($selected, $this->customer->id, $this->product->id);

        $this->assertSame($normalAlternative->id, $alternative?->id);

        $normalAlternative->update(['stock_status' => $stockStatus]);

        $this->assertNull((new FifoService)->nearestExpiryAlternative($selected, $this->customer->id, $this->product->id));
    }

    #[DataProvider('nonNormalStockCases')]
    public function test_non_normal_stock_still_blocks_normal_stock_below_and_prevents_newer_group_selection(string $stockStatus, CageStatus $status): void
    {
        $this->customer->update(['fifo_mode' => FifoMode::STRICT]);
        $old = $this->makeCage(['tgl_masuk' => '2026-10-01', 'placed_at' => '2026-10-01 08:00:00']);
        $blocker = $this->makeCage([
            'stock_status' => $stockStatus,
            'status' => $status,
            'tgl_masuk' => '2026-10-01',
            'placed_at' => '2026-10-01 09:00:00',
            'location_id' => $old->location_id,
        ]);
        $newer = $this->makeCage(['tgl_masuk' => '2026-10-02']);
        $oldAccessible = $this->makeCage(['tgl_masuk' => '2026-10-01', 'jumlah_dus_sisa' => 5]);

        $plan = (new FifoService)->pickPlan($this->customer->id, $this->product->id);

        $this->assertSame([$oldAccessible->id], $plan['cages']->pluck('id')->all());
        $this->assertSame([$old->id], $plan['blocked']['cage_ids']);
        $this->assertSame(20, $plan['blocked']['blocked_dus']);
        $this->assertNotContains($blocker->id, $plan['cages']->pluck('id')->all());
        $this->assertNotContains($newer->id, $plan['cages']->pluck('id')->all());
    }
}
