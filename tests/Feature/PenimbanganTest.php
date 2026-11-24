<?php

namespace Tests\Feature;

use App\Filament\Pages\Penimbangan;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\CageAssetIdGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Menguji langsung acceptance items §12 AGENTS-developer-A.md #1 & #2 lewat
 * halaman Livewire sungguhan (bukan cuma tinker manual seperti sebelumnya):
 * "Input inbound 1 container -> generate 20 cage -> cetak label barcode"
 * dan "Auto-deduct tare berjalan benar untuk 2 jenis palet".
 */
class PenimbanganTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Review 3 S14 (2026-09-08): dropdown Jenis Palet dulu cuma tampil
     * nama polos di daftar pilihan -- tare baru kelihatan SETELAH
     * dipilih (helperText). Operator bisa salah pilih dulu baru sadar
     * tare-nya tidak sesuai. Tare sekarang ikut di label tiap opsi.
     *
     * Revisi P0 Item 1 (2026-09-22): dropdown Jenis Palet manual sudah
     * diganti TextInput "Scan/Ketik Kode Cage" (identitas ASET permanen)
     * -- jenis palet & tare tidak lagi dipilih, tapi terisi OTOMATIS dari
     * aset yang discan/diketik. Test ini menguji intent yang sama (tare
     * langsung kelihatan, tidak perlu langkah manual tambahan) lewat
     * jalur baru: helper text field itu.
     */
    public function test_scanning_cage_asset_kode_shows_pallet_type_and_tare(): void
    {
        $this->actingAs(User::factory()->create());

        $pallet = PalletType::create(['nama' => 'Palet Kayu Standar', 'tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'A-0001', 'barcode' => 'A-0001', 'pallet_type_id' => $pallet->id]);

        Livewire::test(Penimbangan::class)
            ->fillForm(['cage_asset_kode' => $asset->kode])
            ->assertSee('Jenis Palet: Palet Kayu Standar — Tare: 20.00 kg');
    }

    public function test_one_inbound_order_can_generate_20_cages_with_two_pallet_types_and_print_label(): void
    {
        $this->actingAs(User::factory()->create());

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);

        $palletKayu = PalletType::create(['nama' => 'Palet Kayu', 'letter_prefix' => 'A', 'asset_code_prefix' => 'C', 'tare_kg' => 25]);
        $palletPlastik = PalletType::create(['nama' => 'Palet Plastik', 'letter_prefix' => 'B', 'asset_code_prefix' => 'P', 'tare_kg' => 18]);

        // Revisi P0 Item 1: cage asset didaftarkan SEKALI (generate-massal
        // sebelum inbound), baru discan satu-satu ke Penimbangan -- bukan
        // lagi pilih jenis palet manual per cage.
        $kayuAssets = app(CageAssetIdGenerator::class)->generateBatch($palletKayu, 10);
        $plastikAssets = app(CageAssetIdGenerator::class)->generateBatch($palletPlastik, 10);
        $assets = $kayuAssets->concat($plastikAssets);

        foreach ($assets as $asset) {
            Livewire::test(Penimbangan::class)
                ->fillForm([
                    'inbound_id' => $order->id,
                    'product_id' => $product->id,
                    'jumlah_dus' => 10,
                    'cage_asset_kode' => $asset->kode,
                    'gross_kg' => 220,
                    'tare_kg' => (float) $asset->palletType->tare_kg,
                    'lot_no' => 'LOT-1',
                    'stock_status' => 'Normal',
                ])
                ->call('create')
                ->assertHasNoFormErrors();
        }

        $cages = Cage::where('inbound_id', $order->id)->with('cageAsset')->get()->sortBy('cage_id')->values();

        $this->assertCount(20, $cages, '1 container harus bisa generate 20 cage');
        $this->assertEquals(20, $cages->pluck('cage_id')->unique()->count(), 'Semua Cage ID harus unik');

        // Auto-deduct tare benar untuk 2 jenis palet berbeda (net = gross - tare).
        $kayuCages = $cages->filter(fn (Cage $c) => $c->pallet_type_id === $palletKayu->id);
        $plastikCages = $cages->filter(fn (Cage $c) => $c->pallet_type_id === $palletPlastik->id);

        $this->assertCount(10, $kayuCages);
        $this->assertCount(10, $plastikCages);
        $this->assertTrue($kayuCages->every(fn (Cage $c) => (float) $c->net_kg === 195.0), 'gross 220 - tare 25 = 195');
        $this->assertTrue($plastikCages->every(fn (Cage $c) => (float) $c->net_kg === 202.0), 'gross 220 - tare 18 = 202');

        // Setiap cage nulis 1 baris stock_movements tipe IN (kontrak §5/§7).
        $this->assertEquals(20, StockMovement::where('tipe', 'IN')->count());

        // Review #1 D-7: status order otomatis draft -> proses begitu cage
        // pertama dibuat (semua cage baru masih PENDING, belum di-putaway).
        $this->assertEquals('proses', $order->fresh()->status);

        // Cetak label untuk salah satu cage asset -> PDF valid (screen 11).
        // Revisi P0 Item 1 & 2: label sekarang dicetak dari CageAsset
        // (identitas permanen), bukan lagi Cage (siklus isi).
        $response = $this->get(route('cage-assets.label', $cages->first()->cage_asset_id));
        $response->assertOk();
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
    }

    /**
     * Revisi P0 Item 1 (2026-09-22): cage asset yang sudah punya siklus isi
     * aktif (belum di-gate-out) TIDAK BOLEH dipakai untuk inbound baru --
     * satu asset fisik cuma boleh punya SATU isi aktif sekaligus. Ditest
     * lewat dua submit form berurutan (bukan cuma unit test service) untuk
     * membuktikan penolakannya benar-benar sampai ke pengguna form.
     */
    public function test_scanning_an_already_filled_cage_asset_is_rejected(): void
    {
        $this->actingAs(User::factory()->create());

        $customer = Customer::create(['kode' => 'CUST3', 'nama' => 'PT Uji 3']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now(), 'status' => 'proses']);
        $pallet = PalletType::create(['nama' => 'Palet Uji', 'letter_prefix' => 'Z', 'asset_code_prefix' => 'C', 'tare_kg' => 20]);
        $asset = app(CageAssetIdGenerator::class)->generate($pallet);
        $cageAsset = CageAsset::create(['kode' => $asset, 'barcode' => $asset, 'pallet_type_id' => $pallet->id]);

        Livewire::test(Penimbangan::class)
            ->fillForm([
                'inbound_id' => $order->id,
                'product_id' => $product->id,
                'jumlah_dus' => 10,
                'cage_asset_kode' => $cageAsset->kode,
                'gross_kg' => 220,
                'tare_kg' => 20,
                'lot_no' => 'LOT-A',
                'stock_status' => 'Normal',
            ])
            ->call('create');

        // Scan asset yang sama lagi -- harus ditolak, bukan bikin cage kedua.
        Livewire::test(Penimbangan::class)
            ->fillForm([
                'inbound_id' => $order->id,
                'product_id' => $product->id,
                'jumlah_dus' => 5,
                'cage_asset_kode' => $cageAsset->kode,
                'gross_kg' => 100,
                'tare_kg' => 20,
                'lot_no' => 'LOT-B',
                'stock_status' => 'Normal',
            ])
            ->call('create');

        $this->assertSame(1, Cage::where('cage_asset_id', $cageAsset->id)->count(), 'tidak boleh ada cage kedua untuk asset yang sama');
    }

    /**
     * Review #1 D-7 (2026-08-31): status order dulu 100% dropdown manual,
     * bisa nyangkut "proses" walau cage-nya sudah keluar semua. Sekarang
     * App\Models\InboundOrder::syncStatusFromCages() yang menghitung ulang
     * status berdasarkan status cage-cage-nya.
     */
    public function test_order_status_stays_draft_until_first_cage_created(): void
    {
        $this->actingAs(User::factory()->create());

        $customer = Customer::create(['kode' => 'CUST2', 'nama' => 'PT Uji 2']);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now(), 'status' => 'draft']);

        $this->assertEquals('draft', $order->fresh()->status, 'Belum ada cage sama sekali -- status tidak diapa-apakan.');
    }
}
