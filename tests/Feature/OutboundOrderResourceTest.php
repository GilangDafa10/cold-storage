<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\OutboundWork;
use App\Filament\Resources\OutboundOrderResource\Pages\ListOutboundOrders;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OutboundOrderResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    private function seedStock(Product $product, int $cartons): void
    {
        $number = Cage::count() + 1;
        $pallet = PalletType::firstOrCreate(['nama' => 'Test Outbound'], ['tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'O-'.$number, 'barcode' => 'O-'.$number, 'pallet_type_id' => $pallet->id]);
        $inbound = InboundOrder::create(['customer_id' => $product->customer_id, 'tanggal' => today()]);
        $location = Location::create(['kode' => 'TEST-'.$number, 'chamber' => '1']);
        Cage::create(['cage_asset_id' => $asset->id, 'inbound_id' => $inbound->id, 'customer_id' => $product->customer_id, 'product_id' => $product->id, 'pallet_type_id' => $pallet->id, 'jumlah_dus_awal' => $cartons, 'jumlah_dus_sisa' => $cartons, 'gross_kg' => $cartons * 10 + 20, 'tare_kg' => 20, 'net_kg' => $cartons * 10, 'lot_no' => 'LOT', 'tgl_masuk' => today()->subDay(), 'placed_at' => now(), 'location_id' => $location->id, 'status' => CageStatus::STORED, 'stock_status' => 'Normal']);
    }

    public function test_create_outbound_order_with_multiple_lines_via_repeater(): void
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $productA = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU-A', 'deskripsi' => 'Produk A', 'uom' => 'dus']);
        $productB = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU-B', 'deskripsi' => 'Produk B', 'uom' => 'ton']);

        $this->seedStock($productA, 50);
        $productB->update(['berat_per_dus' => 10]);
        $this->seedStock($productB, 350);
        Livewire::test(OutboundWork::class)->call('newOrder')
            ->fillForm([
                'customer_id' => $customer->id,
                'tanggal' => now()->toDateString(),
                'tujuan' => 'Jakarta',
                'no_kendaraan' => 'B 1234 CD',
                'lines' => [
                    ['product_id' => $productA->id, 'qty_diminta' => 50, 'uom' => 'dus'],
                    ['product_id' => $productB->id, 'qty_diminta' => 3.5, 'uom' => 'ton'],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $order = OutboundOrder::firstOrFail();
        $this->assertSame(2, $order->lines()->count());
        $this->assertTrue((bool) str($order->no)->startsWith('OUT-'.now()->format('ymd').'-'));
        $this->assertDatabaseHas('outbound_lines', ['product_id' => $productA->id, 'qty_diminta' => 50, 'uom' => 'dus']);
        $this->assertDatabaseHas('outbound_lines', ['product_id' => $productB->id, 'uom' => 'ton']);
    }

    public function test_order_number_increments_per_day(): void
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);

        $this->seedStock($product, 20);
        foreach (range(1, 2) as $i) {
            Livewire::test(OutboundWork::class)->call('newOrder')
                ->fillForm([
                    'customer_id' => $customer->id,
                    'tanggal' => now()->toDateString(),
                    'lines' => [['product_id' => $product->id, 'qty_diminta' => 10, 'uom' => 'dus']],
                ])
                ->call('save')
                ->assertHasNoFormErrors();
        }

        $numbers = OutboundOrder::orderBy('id')->pluck('no')->all();
        $this->assertCount(2, array_unique($numbers));
        $this->assertStringEndsWith('-0001', $numbers[0]);
        $this->assertStringEndsWith('-0002', $numbers[1]);
    }

    /**
     * Revisi lanjutan #15 (2026-09-23): checkbox biaya transaksi otomatis
     * (Plug In/Overtime) -- pastikan benar-benar tersimpan lewat form
     * Filament sungguhan, bukan cuma lewat Model::create() langsung
     * seperti di InvoiceGenerationServiceTest.
     */
    public function test_plugin_and_overtime_hours_are_saved_as_decimals(): void
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);

        $this->seedStock($product, 10);
        Livewire::test(OutboundWork::class)->call('newOrder')
            ->fillForm([
                'customer_id' => $customer->id,
                'tanggal' => now()->toDateString(),
                'plugin_jam' => 2.5,
                'overtime_jam' => 1.25,
                'lines' => [['product_id' => $product->id, 'qty_diminta' => 10, 'uom' => 'dus']],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $order = OutboundOrder::firstOrFail();
        $this->assertSame('2.50', (string) $order->plugin_jam);
        $this->assertSame('1.25', (string) $order->overtime_jam);
    }

    public function test_table_shows_tanggal_in_dmy_format(): void
    {
        // Review #1 3.1 (sisa, ditemukan 2026-09-02): kolom tanggal di
        // list Outbound Order masih default Filament ("Aug 26, 2026"),
        // terlewat saat fix 3.1 sebelumnya cuma menyentuh sisi A.
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $order = OutboundOrder::create([
            'customer_id' => $customer->id,
            'tanggal' => '2026-08-26',
            'status' => 'draft',
        ]);
        OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $product->id, 'qty_diminta' => 10, 'uom' => 'dus']);

        Livewire::test(ListOutboundOrders::class)
            ->assertTableColumnFormattedStateSet('tanggal', '26/08/2026', $order);
    }

    public function test_table_shows_status_as_human_readable_label(): void
    {
        // Review #1 3.3 (sisa, ditemukan 2026-09-02): kolom status di list
        // Outbound Order masih tampil mentah "draft"/"proses"/"selesai" --
        // warna badge sudah benar, cuma teksnya belum diformat.
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $order = OutboundOrder::create([
            'customer_id' => $customer->id,
            'tanggal' => '2026-08-26',
            'status' => 'proses',
        ]);
        OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $product->id, 'qty_diminta' => 10, 'uom' => 'dus']);

        Livewire::test(ListOutboundOrders::class)
            ->assertTableColumnFormattedStateSet('status', 'Proses', $order);
    }
}
