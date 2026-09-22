<?php

namespace Tests\Feature;

use App\Filament\Pages\LaporanJatuhTempoPeriode;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PricingType;
use App\Models\Product;
use App\Models\RateCard;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Review #1 (2026-09-02): spek §14 minta bahasa aplikasi Indonesia. Teks
 * statis (label, tombol) sudah ditulis manual Indonesia di seluruh app,
 * TAPI setiap translatedFormat() (nama bulan di PDF invoice, footer PDF
 * bersama `pdf.layout` yang dipakai SEMUA dokumen cetak baik sisi A
 * maupun B, label cage, laporan jatuh tempo periode) diam-diam tergantung
 * config('app.locale') -- yang production-nya masih 'en' (lihat
 * .env.example, dan APP_LOCALE production di server BUKAN file ini,
 * developer tidak punya akses SSH untuk mengubahnya langsung).
 *
 * Test ini MEMBUKTIKAN kode-nya sendiri sudah benar & siap -- begitu
 * config('app.locale') di production diubah ke 'id', keluarannya otomatis
 * jadi "26 Agustus 2026", bukan "26 August 2026" -- TANPA perlu ubah kode
 * apa pun lagi. Locale di-set eksplisit di dalam test (bukan mengandalkan
 * .env test), supaya test ini tetap hijau apa pun locale environment
 * testing-nya, dan benar-benar menguji kemampuan Carbon 'id' itu sendiri.
 */
class LocaleFormattingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());

        // Agustus dipilih SENGAJA -- salah satu dari sedikit nama bulan
        // yang benar-benar beda kata antara Indonesia & Inggris (beda
        // dengan April/September/November yang kebetulan sama persis di
        // kedua bahasa), jadi test ini benar-benar bisa gagal kalau
        // locale-nya salah, bukan kebetulan lolos.
        Carbon::setTestNow(Carbon::parse('2026-08-26 08:35:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_invoice_pdf_and_shared_layout_footer_use_indonesian_month_names_once_locale_is_id(): void
    {
        App::setLocale('id');

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        RateCard::create([
            'customer_id' => $customer->id,
            'pricing_type_id' => PricingType::where('nama', 'Per Palet / Periode 30 Hari')->value('id'),
            'tarif' => 100000,
            'minimum' => 0,
            'biaya_handling' => 0,
        ]);
        $invoice = Invoice::create([
            'customer_id' => $customer->id,
            'metode' => 'Per Palet / Periode 30 Hari',
            'periode_awal' => '2026-07-27',
            'periode_akhir' => '2026-08-26',
            'subtotal' => 100000,
            'ppn' => 0,
            'total' => 100000,
            'status' => 'draft',
        ])->fresh();
        $invoice->load(['customer', 'lines']);

        $html = view('pdf.invoice', ['invoice' => $invoice])->render();

        // Tanggal invoice (dari created_at, di-freeze ke 26 Agustus 2026).
        $this->assertStringContainsString('26 Agustus 2026', $html);
        $this->assertStringNotContainsString('26 August 2026', $html);

        // Footer pdf.layout -- shared oleh SEMUA dokumen cetak, bukan
        // cuma invoice (Label Cage & Tanda Terima milik A, Surat Jalan
        // milik B, semuanya extends pdf.layout yang sama).
        $this->assertStringContainsString('26 Agustus 2026 08:35', $html);
        $this->assertStringNotContainsString('26 August 2026 08:35', $html);
    }

    public function test_locale_still_falls_back_to_english_when_left_unfixed(): void
    {
        // Kontrol negatif -- buktikan test di atas BENAR-BENAR menguji
        // sesuatu yang nyata (bisa gagal), bukan assertion yang selalu
        // lolos. Locale dibiarkan default (production hari ini) dan
        // hasilnya harus "August", bukan "Agustus" -- persis gejala nyata
        // yang dilihat di intern.getcore.id.
        App::setLocale('en');

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $invoice = Invoice::create([
            'customer_id' => $customer->id,
            'metode' => 'Per Palet / Periode 30 Hari',
            'periode_awal' => '2026-07-27',
            'periode_akhir' => '2026-08-26',
            'subtotal' => 100000,
            'ppn' => 0,
            'total' => 100000,
            'status' => 'draft',
        ])->fresh();
        $invoice->load(['customer', 'lines']);

        $html = view('pdf.invoice', ['invoice' => $invoice])->render();

        $this->assertStringContainsString('26 August 2026', $html);
    }

    public function test_laporan_jatuh_tempo_periode_month_label_is_indonesian_once_locale_is_id(): void
    {
        App::setLocale('id');

        Livewire::test(LaporanJatuhTempoPeriode::class)
            ->assertSee('Agustus 2026')
            ->assertDontSee('August 2026');
    }
}
