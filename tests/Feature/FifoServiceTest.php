<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Services\FifoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_partial_cage_takes_priority_over_older_stored_cage(): void
    {
        $olderStored = $this->makeCage(['cage_id' => 'CG-OLD', 'barcode' => 'CG-OLD', 'tgl_masuk' => now()->subDays(20)]);
        // Cage sisa dari partial pick sebelumnya -- tgl_masuk lebih baru,
        // tapi HARUS tetap didahulukan (AGENTS-developer-B.md §4 poin 8).
        $partial = $this->makeCage([
            'cage_id' => 'CG-PARTIAL',
            'barcode' => 'CG-PARTIAL',
            'status' => CageStatus::PARTIAL->value,
            'jumlah_dus_sisa' => 5,
            'tgl_masuk' => now()->subDays(3),
        ]);

        $cages = (new FifoService)->availableCagesFifoOrder($this->customer->id, $this->product->id);

        $this->assertSame($partial->id, $cages->first()->id);
        $this->assertSame($olderStored->id, $cages->last()->id);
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

        (new FifoService)->generatePickList($order->fresh());
        $existingPick = Pick::where('outbound_id', $order->id)->firstOrFail();
        $existingPick->update(['dus_aktual' => 5, 'net_kg_keluar' => 100, 'picked_at' => now()]);

        // Tambah baris SKU baru lalu generate ulang -- pick yang sudah
        // discan tidak boleh hilang.
        OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $this->product->id, 'qty_diminta' => 3, 'uom' => 'dus']);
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
     * FEFO per customer -- setting default TIDAK diubah (FIFO), harus
     * eksplisit di-set FEFO dulu baru urutannya berubah.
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
        // Customer TIDAK di-set FEFO (default fifo_mode='fifo' dari
        // migration) -- urutan harus tetap murni tgl_masuk, sama seperti
        // sebelum item #4 ada, walau ada cage dengan expiry lebih dekat.
        $older = $this->makeCage(['tgl_masuk' => now()->subDays(20), 'expiry_date' => now()->addDays(60)]);
        $newerButNearExpiry = $this->makeCage(['tgl_masuk' => now()->subDays(1), 'expiry_date' => now()->addDays(5)]);

        $cages = (new FifoService)->availableCagesFifoOrder($this->customer->id, $this->product->id);

        $this->assertSame($older->id, $cages->first()->id);
        $this->assertSame($newerButNearExpiry->id, $cages->last()->id);
    }

    public function test_fefo_mode_still_prioritizes_partial_cage_over_nearer_expiry_stored_cage(): void
    {
        $this->customer->update(['fifo_mode' => 'fefo']);

        // STORED dengan expiry jauh lebih dekat -- TAPI cage PARTIAL
        // (sisa pick sebelumnya) tetap harus didahulukan di KEDUA mode,
        // ini invarian yang tidak boleh berubah oleh item #4.
        $partial = $this->makeCage(['status' => CageStatus::PARTIAL->value, 'jumlah_dus_sisa' => 5, 'expiry_date' => now()->addDays(60)]);
        $this->makeCage(['expiry_date' => now()->addDays(3)]);

        $cages = (new FifoService)->availableCagesFifoOrder($this->customer->id, $this->product->id);

        $this->assertSame($partial->id, $cages->first()->id);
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
}
