<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Models\Cage;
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

        return Cage::create(array_merge([
            'cage_id' => "CG-TEST-{$seq}",
            'barcode' => "CG-TEST-{$seq}",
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
        Cage::create([
            'cage_id' => 'CG-OTHER-CUST',
            'barcode' => 'CG-OTHER-CUST',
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
        Cage::create([
            'cage_id' => 'CG-OTHER-PRODUCT',
            'barcode' => 'CG-OTHER-PRODUCT',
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
}
