<?php

namespace Tests\Feature;

use App\Filament\Pages\Penimbangan;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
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
     */
    public function test_pallet_type_dropdown_options_show_tare_weight(): void
    {
        $this->actingAs(User::factory()->create());

        PalletType::create(['nama' => 'Palet Kayu Standar', 'tare_kg' => 20]);
        PalletType::create(['nama' => 'Palet Plastik Food Grade', 'tare_kg' => 15]);

        // tare_kg di-cast decimal:2 (App\Models\PalletType) -- "20.00",
        // bukan "20", sama persis format yang sudah dipakai helperText
        // yang sudah ada di bawah select ini.
        Livewire::test(Penimbangan::class)
            ->assertSee('Palet Kayu Standar (Tare: 20.00 kg)')
            ->assertSee('Palet Plastik Food Grade (Tare: 15.00 kg)');
    }

    public function test_one_inbound_order_can_generate_20_cages_with_two_pallet_types_and_print_label(): void
    {
        $this->actingAs(User::factory()->create());

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);

        $palletKayu = PalletType::create(['nama' => 'Palet Kayu', 'tare_kg' => 25]);
        $palletPlastik = PalletType::create(['nama' => 'Palet Plastik', 'tare_kg' => 18]);

        for ($i = 1; $i <= 20; $i++) {
            $pallet = $i % 2 === 0 ? $palletKayu : $palletPlastik;

            Livewire::test(Penimbangan::class)
                ->fillForm([
                    'inbound_id' => $order->id,
                    'product_id' => $product->id,
                    'jumlah_dus' => 10,
                    'pallet_type_id' => $pallet->id,
                    'gross_kg' => 220,
                    'lot_no' => 'LOT-1',
                    'stock_status' => 'Normal',
                ])
                ->call('create')
                ->assertHasNoFormErrors();
        }

        $cages = Cage::where('inbound_id', $order->id)->orderBy('cage_id')->get();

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

        // Cetak label untuk salah satu cage -> PDF valid (screen 11).
        $response = $this->get(route('cages.label', $cages->first()));
        $response->assertOk();
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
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
