<?php

namespace Tests\Feature;

use App\Filament\Pages\LaporanMovementLog;
use App\Filament\Pages\LaporanStockByLocation;
use App\Filament\Pages\Penimbangan;
use App\Filament\Resources\CageResource;
use App\Filament\Resources\PalletTypeResource;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Review 3 S3 (2026-09-08): reviewer eksternal ketemu pemisah desimal tidak
 * konsisten di seluruh app -- dalam SATU form Penimbangan saja, Berat Kotor
 * tampil "215,5" (koma) sementara Berat Bersih di bawahnya "195.5 kg (=
 * 215.5 − 20.00)" (titik, dan bahkan tidak konsisten SENDIRI antar angka
 * dalam kalimat yang sama). Movement Log pakai "195,5". Jenis Palet
 * menampilkan "20" polos sedangkan di form muncul "20.00 kg".
 *
 * Root cause & fix lengkap ada di komentar
 * AppServiceProvider::forceConsistentDecimalFormatting() -- tes di sini
 * memverifikasi HASIL AKHIR yang sungguhan tampil ke user (lewat kolom
 * tabel Filament sungguhan, bukan cuma baca config), bukan cuma bahwa
 * konfigurasinya di-set.
 */
class DecimalFormatConsistencyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->supervisor()->create());
    }

    protected function makeCageWithNetKg(float $netKg = 195.5): Cage
    {
        $customer = Customer::create(['kode' => 'C'.rand(100000, 999999), 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU'.rand(100000, 999999), 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet '.rand(100000, 999999), 'tare_kg' => 20]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $location = Location::create(['kode' => 'LOC-'.rand(100000, 999999), 'chamber' => 'A']);
        $cageAsset = CageAsset::create(['kode' => 'CG-'.rand(1000000, 9999999), 'barcode' => 'CG-'.rand(1000000, 9999999), 'pallet_type_id' => $pallet->id]);

        return Cage::create([
            'cage_asset_id' => $cageAsset->id,
            'inbound_id' => $order->id,
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'lot_no' => 'LOT-'.rand(100000, 999999),
            'jumlah_dus_awal' => 10,
            'jumlah_dus_sisa' => 10,
            'pallet_type_id' => $pallet->id,
            'gross_kg' => $netKg + 20,
            'tare_kg' => 20,
            'net_kg' => $netKg,
            'location_id' => $location->id,
            'status' => 'STORED',
            'stock_status' => 'Normal',
            'tgl_masuk' => now(),
        ]);
    }

    /**
     * Temuan persis: "Movement Log memakai '195,5'". Root cause: kolom
     * ->numeric() tanpa argumen lewat Number::format() locale-aware, dan
     * APP_LOCALE=id (id_ID pakai koma sebagai pemisah desimal). Setelah
     * fix, harus "195.50" -- titik, 2 desimal penuh, sama seperti PDF
     * Movement Log (resources/views/pdf/laporan-movement-log.blade.php)
     * yang sudah benar sejak awal (baca atribut Eloquent langsung, bukan
     * lewat jalur ->numeric() Filament).
     */
    public function test_movement_log_net_kg_column_uses_period_not_comma(): void
    {
        $cage = $this->makeCageWithNetKg(195.5);
        $movement = StockMovement::create([
            'cage_id' => $cage->id,
            'tipe' => 'IN',
            'dus' => 10,
            'net_kg' => 195.5,
            'tanggal' => now(),
            'ref_type' => InboundOrder::class,
            'ref_id' => $cage->inbound_id,
        ]);

        Livewire::test(LaporanMovementLog::class)
            ->assertTableColumnStateSet('net_kg', '195.50', $movement);
    }

    public function test_cage_resource_table_net_kg_column_uses_period_not_comma(): void
    {
        $cage = $this->makeCageWithNetKg(195.5);

        Livewire::test(CageResource\Pages\ListCages::class)
            ->assertTableColumnStateSet('net_kg', '195.50', $cage);
    }

    public function test_laporan_stock_by_location_net_kg_column_uses_period_not_comma(): void
    {
        $cage = $this->makeCageWithNetKg(500);

        Livewire::test(LaporanStockByLocation::class)
            ->assertTableColumnStateSet('net_kg', '500.00', $cage);
    }

    /**
     * Temuan persis: "Jenis Palet menampilkan '20' sedangkan di form
     * muncul '20.00 kg'." -- ->numeric() tanpa decimalPlaces eksplisit
     * membuang trailing zero, beda dari helper text Penimbangan (S14) yang
     * selalu tampil 2 desimal. Setelah fix, keduanya harus sama: "20.00".
     */
    public function test_pallet_type_table_tare_kg_column_always_shows_two_decimals(): void
    {
        $pallet = PalletType::create(['nama' => 'Palet Uji '.rand(100000, 999999), 'tare_kg' => 20]);

        Livewire::test(PalletTypeResource\Pages\ListPalletTypes::class)
            ->assertTableColumnStateSet('tare_kg', '20.00', $pallet);
    }

    /**
     * Temuan persis: satu form Penimbangan menampilkan "195.5 kg (= 215.5
     * − 20.00)" -- net & gross cuma 1 desimal (float mentah, trailing zero
     * hilang) sementara tare 2 desimal (atribut Eloquent decimal:2) --
     * TIDAK KONSISTEN dalam SATU kalimat yang sama. Setelah fix, ketiganya
     * harus 2 desimal penuh.
     */
    public function test_penimbangan_berat_bersih_preview_is_internally_consistent_two_decimals(): void
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $pallet = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $cageAsset = CageAsset::create(['kode' => 'A-0001', 'barcode' => 'A-0001', 'pallet_type_id' => $pallet->id]);

        Livewire::test(Penimbangan::class)
            ->fillForm([
                'inbound_id' => $order->id,
                'product_id' => $product->id,
                'cage_asset_kode' => $cageAsset->kode,
                'gross_kg' => 215.5,
                'tare_kg' => 20,
            ])
            ->assertSee('195.50 kg (= 215.50 − 20.00)');
    }
}
