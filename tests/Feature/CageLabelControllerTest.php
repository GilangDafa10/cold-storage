<?php

namespace Tests\Feature;

use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Label Cage (screen 11, prd.md §5.7). Layout dirombak (2026-08-27) ke QR
 * + info "Cage ke- N/Total" atas permintaan pemilik proyek — lihat
 * App\Services\BarcodeService & PROGRESS.md untuk catatan deviasi dari
 * prd.md §6 (Code128 -> QR). PDF binary tidak gampang di-assert isinya
 * (dompdf embed font dsb), jadi fokus tes di sini: (a) endpoint tetap
 * jalan & valid, (b) logika hitung posisi cage di App\Models\Cage yang
 * dipakai controller benar-benar teruji sendiri, terpisah dari rendering.
 */
class CageLabelControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function makeCage(InboundOrder $order, Product $product, Customer $customer, PalletType $pallet, string $cageId): Cage
    {
        return Cage::create([
            'cage_id' => $cageId,
            'barcode' => $cageId,
            'inbound_id' => $order->id,
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'jumlah_dus_awal' => 10,
            'jumlah_dus_sisa' => 10,
            'pallet_type_id' => $pallet->id,
            'gross_kg' => 120,
            'tare_kg' => 20,
            'net_kg' => 100,
            'lot_no' => 'LOT-1',
            'stock_status' => 'Normal',
            'status' => 'PENDING',
            'tgl_masuk' => now(),
        ]);
    }

    /**
     * Review 3 S5 (2026-09-08): nama pelanggan tercetak terpotong di
     * label fisik ("PT Sumber Rej..."). Font .customer-name diperkecil
     * 22px->15px + Str::limit dinaikkan 13->24 karakter -- nowrap +
     * overflow:hidden TETAP dipertahankan (BUKAN dihapus/diganti wrap 2
     * baris, itu TERBUKTI bikin dompdf pecah ke halaman 2, lihat komentar
     * panjang di pdf/label-cage.blade.php & test pagination di bawah).
     * View di-render langsung (bukan lewat PDF binary -- lihat docblock
     * class ini) supaya bisa assert teks mentahnya persis.
     */
    public function test_customer_name_no_longer_truncated_for_realistic_length(): void
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Sumber Rejeki Frozen', 'alamat' => 'Jl. Industri Raya No. 12, Cikarang']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'AYM-01', 'deskripsi' => 'Ayam Fillet Beku', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $cage = $this->makeCage($order, $product, $customer, $pallet, 'CG-1');

        $html = view('pdf.label-cage', [
            'cage' => $cage->load(['product', 'customer']),
            'qrDataUri' => (new \App\Services\BarcodeService)->toQrSvgDataUri($cage->barcode, 220),
            'cagePosition' => 1,
            'cageTotal' => 1,
        ])->render();

        // Nama pelanggan 23 karakter harus muat UTUH sebagai satu
        // substring persis -- kalau masih ke-Str::limit, yang muncul
        // adalah versi terpotong + karakter ellipsis (…), bukan string
        // "PT Sumber Rejeki Frozen" utuh seperti ini.
        $this->assertStringContainsString('PT Sumber Rejeki Frozen', $html);
    }

    public function test_label_endpoint_returns_valid_pdf(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji', 'alamat' => 'Jl. Uji No. 1']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $cage = $this->makeCage($order, $product, $customer, $pallet, 'CG-1');

        $response = $this->get(route('cages.label', $cage));

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
    }

    /**
     * Regresi (2026-08-27): layout awal (nested <table> di dalam <td>)
     * lolos "PDF valid" tapi ternyata dompdf diam-diam memecah kontennya
     * ke HALAMAN KEDUA — separuh info (Cage ke-N/Total, Berat Bersih,
     * Jumlah Dus, Tanggal Masuk) TIDAK AKAN PERNAH ke-print di sticker
     * fisik (cuma page 1 yang dicetak). Ketauan lewat verifikasi visual
     * sungguhan (render ke PNG, bukan cuma cek response valid), bukan
     * dari test otomatis manapun sebelumnya — makanya ditambah di sini,
     * supaya regresi yang sama tidak lolos lagi diam-diam.
     */
    public function test_label_pdf_is_exactly_one_page_not_split_across_pages(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji', 'alamat' => 'Jl. Uji No. 1, Kota Uji, Provinsi Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji Panjang Sekali Namanya', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $cage = $this->makeCage($order, $product, $customer, $pallet, 'CG-1');

        // Font "Anton" WAJIB didaftarkan di sini juga, persis seperti yang
        // dilakukan CageLabelController -- kalau tidak, test ini menguji
        // skenario yang TIDAK PERNAH terjadi di production (font fallback
        // ke DejaVu Sans yang jauh lebih lebar), dan bisa lolos/gagal
        // secara keliru dibanding perilaku sungguhan.
        \Barryvdh\DomPDF\Facade\Pdf::getDomPDF()->getFontMetrics()->registerFont(
            ['family' => 'Anton', 'weight' => 'normal', 'style' => 'normal'],
            resource_path('fonts/Anton-Regular.ttf'),
        );

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.label-cage', [
            'cage' => $cage->load(['product', 'customer']),
            'qrDataUri' => (new \App\Services\BarcodeService)->toQrSvgDataUri($cage->barcode, 220),
            'cagePosition' => 1,
            'cageTotal' => 1,
        ])->setPaper([0, 0, 100 * 2.8346, 60 * 2.8346]);

        $pdf->output(); // force render, page count baru terisi setelahnya.

        $this->assertSame(1, $pdf->getDomPDF()->getCanvas()->get_page_count());
    }

    public function test_label_endpoint_does_not_crash_when_customer_address_is_blank(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        // alamat sengaja null -> blade pakai @if, pastikan tidak crash.
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $cage = $this->makeCage($order, $product, $customer, $pallet, 'CG-1');

        $this->get(route('cages.label', $cage))->assertOk();
    }

    public function test_cage_position_among_inbound_siblings_is_computed_correctly(): void
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);

        $cage1 = $this->makeCage($order, $product, $customer, $pallet, 'CG-1');
        $cage2 = $this->makeCage($order, $product, $customer, $pallet, 'CG-2');
        $cage3 = $this->makeCage($order, $product, $customer, $pallet, 'CG-3');

        $this->assertSame([1, 3], $cage1->positionAmongInboundSiblings());
        $this->assertSame([2, 3], $cage2->positionAmongInboundSiblings());
        $this->assertSame([3, 3], $cage3->positionAmongInboundSiblings());
    }

    public function test_cage_position_is_one_of_one_when_it_has_no_siblings(): void
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);

        $cage = $this->makeCage($order, $product, $customer, $pallet, 'CG-1');

        $this->assertSame([1, 1], $cage->positionAmongInboundSiblings());
    }
}
