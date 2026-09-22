<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\LaporanJatuhTempoPeriode;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\PalletType;
use App\Models\PricingType;
use App\Models\Product;
use App\Models\RateCard;
use App\Models\User;
use App\Services\InvoiceGenerationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class LaporanJatuhTempoPeriodeTest extends TestCase
{
    use RefreshDatabase;

    protected Customer $customer;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());

        Carbon::setTestNow(Carbon::parse('2026-06-15'));

        $this->customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function makeCage(array $overrides = []): Cage
    {
        static $seq = 0;
        $seq++;

        $palletType = PalletType::create(['nama' => "Palet {$seq}", 'tare_kg' => 20]);
        $inbound = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now()]);

        return Cage::create(array_merge([
            'cage_id' => "CG-TEST-{$seq}",
            'barcode' => "CG-TEST-{$seq}",
            'inbound_id' => $inbound->id,
            'product_id' => $this->product->id,
            'customer_id' => $this->customer->id,
            'jumlah_dus_awal' => 20,
            'jumlah_dus_sisa' => 20,
            'pallet_type_id' => $palletType->id,
            'gross_kg' => 420,
            'tare_kg' => 20,
            'net_kg' => 400,
            'lot_no' => 'LOT1',
            'status' => CageStatus::STORED->value,
            'tgl_masuk' => now(),
        ], $overrides));
    }

    public function test_cage_active_this_month_appears(): void
    {
        // "Sekarang" = 15 Juni 2026. Cage masuk 4 Mei -- aktif sepanjang
        // Juni (belum keluar), jadi harus muncul untuk bulan Juni.
        $cage = $this->makeCage(['tgl_masuk' => Carbon::parse('2026-05-04')]);
        RateCard::create([
            'customer_id' => $this->customer->id, 'product_id' => null,
            'pricing_type_id' => PricingType::where('nama', 'Per Palet / Periode 30 Hari')->value('id'), 'tarif' => 150000, 'minimum' => 0, 'biaya_handling' => 0,
        ]);

        $due = Livewire::test(LaporanJatuhTempoPeriode::class)->instance()->dueCages();

        $this->assertCount(1, $due);
        $this->assertSame($cage->id, $due->first()['cage']->id);
        // Revisi P0 Item 3 Gap 2 (2026-09-22): tgl_mulai sekarang = hari
        // setelah terakhir tertagih (belum pernah ditagih -> tgl_masuk itu
        // sendiri), BUKAN selalu awal bulan kalender seperti versi lama --
        // konsisten dengan cara InvoiceGenerationService menghitung.
        $this->assertTrue($due->first()['tgl_mulai']->isSameDay(Carbon::parse('2026-05-04')));
        $this->assertTrue($due->first()['tgl_selesai']->isSameDay(Carbon::parse('2026-06-30')));
    }

    public function test_cage_entering_long_ago_still_appears_for_current_month(): void
    {
        // Cage masuk 1 Januari, "sekarang" 15 Juni -- perbedaan dari model
        // lama (bulan kalender tidak peduli sudah berapa lama, cuma peduli
        // aktif atau tidak di bulan yang sedang dicek).
        $cage = $this->makeCage(['tgl_masuk' => Carbon::parse('2026-01-01')]);
        RateCard::create([
            'customer_id' => $this->customer->id, 'product_id' => null,
            'pricing_type_id' => PricingType::where('nama', 'Per Palet / Periode 30 Hari')->value('id'), 'tarif' => 150000, 'minimum' => 0, 'biaya_handling' => 0,
        ]);

        $due = Livewire::test(LaporanJatuhTempoPeriode::class)->instance()->dueCages();

        $this->assertTrue($due->pluck('cage.id')->contains($cage->id));
    }

    public function test_cage_entering_next_month_does_not_appear_yet(): void
    {
        // "Sekarang" = 15 Juni 2026. Cage baru masuk bulan depan (Juli) --
        // belum aktif sama sekali di Juni, tidak boleh muncul.
        $cage = $this->makeCage(['tgl_masuk' => Carbon::parse('2026-07-01')]);
        RateCard::create([
            'customer_id' => $this->customer->id, 'product_id' => null,
            'pricing_type_id' => PricingType::where('nama', 'Per Palet / Periode 30 Hari')->value('id'), 'tarif' => 150000, 'minimum' => 0, 'biaya_handling' => 0,
        ]);

        $due = Livewire::test(LaporanJatuhTempoPeriode::class)->instance()->dueCages();

        $this->assertTrue($due->pluck('cage.id')->doesntContain($cage->id));
    }

    public function test_already_billed_period_does_not_appear_again(): void
    {
        $cage = $this->makeCage(['tgl_masuk' => Carbon::parse('2026-05-04')]);
        RateCard::create([
            'customer_id' => $this->customer->id, 'product_id' => null,
            'pricing_type_id' => PricingType::where('nama', 'Per Palet / Periode 30 Hari')->value('id'), 'tarif' => 150000, 'minimum' => 0, 'biaya_handling' => 0,
        ]);

        app(InvoiceGenerationService::class)->generateForCustomer($this->customer, now());

        $due = Livewire::test(LaporanJatuhTempoPeriode::class)->instance()->dueCages();

        $this->assertTrue($due->pluck('cage.id')->doesntContain($cage->id));
    }

    public function test_cage_without_period_rate_card_is_ignored(): void
    {
        $this->makeCage(['tgl_masuk' => Carbon::parse('2026-05-04')]);
        RateCard::create([
            'customer_id' => $this->customer->id, 'product_id' => null,
            'pricing_type_id' => PricingType::where('nama', 'Per Kg / Hari')->value('id'), 'tarif' => 100, 'minimum' => 0, 'biaya_handling' => 0,
        ]);

        $due = Livewire::test(LaporanJatuhTempoPeriode::class)->instance()->dueCages();

        $this->assertCount(0, $due);
    }

    /**
     * Review 3 K4 (2026-09-08): reviewer eksternal ketemu cage BERSTATUS
     * OUT (fisik sudah keluar gudang -- 0 dus sisa, tanpa lokasi) tetap
     * dijadwalkan "jatuh tempo periode baru" di halaman ini, padahal
     * mesin invoice sungguhan (InvoiceGenerationService) TIDAK menagihnya
     * (sudah diverifikasi manual). Halaman ini tugasnya kasih tahu admin
     * APA YANG jatuh tempo SEBELUM tekan Generate -- kalau isinya salah,
     * admin bisa kira ada yang belum tertagih lalu nagih manual (tagihan
     * ganda). PENDING/STORED/PARTIAL/PICKED semua TETAP fisik ada di
     * gudang (lihat status PICKED di Daftar Cage: dus_sisa=0 tapi lokasi
     * masih terisi) -- cuma OUT yang benar-benar sudah pergi, jadi cuma
     * OUT yang dikecualikan.
     */
    public function test_cage_with_out_status_is_excluded_even_if_period_due(): void
    {
        $outCage = $this->makeCage([
            'tgl_masuk' => Carbon::parse('2026-05-04'),
            'status' => CageStatus::OUT->value,
            'jumlah_dus_sisa' => 0,
            'location_id' => null,
        ]);
        $stillStoredCage = $this->makeCage([
            'tgl_masuk' => Carbon::parse('2026-05-04'),
            'status' => CageStatus::STORED->value,
        ]);
        RateCard::create([
            'customer_id' => $this->customer->id, 'product_id' => null,
            'pricing_type_id' => PricingType::where('nama', 'Per Palet / Periode 30 Hari')->value('id'), 'tarif' => 150000, 'minimum' => 0, 'biaya_handling' => 0,
        ]);

        $due = Livewire::test(LaporanJatuhTempoPeriode::class)->instance()->dueCages();

        $this->assertTrue($due->pluck('cage.id')->doesntContain($outCage->id), 'Cage OUT (sudah keluar gudang) tidak boleh ikut dijadwalkan jatuh tempo.');
        $this->assertTrue($due->pluck('cage.id')->contains($stillStoredCage->id), 'Cage STORED (masih fisik di gudang) tetap harus dijadwalkan jatuh tempo.');
    }

    /**
     * UI redesign (2026-09-08, user lapor halaman ini "flat banget" --
     * cuma <p> + <table> mentah tanpa pembungkus). Diganti <x-filament::section>
     * + badge jumlah + badge Metode berwarna + empty state positif.
     * Test ini pastikan render sukses & elemen barunya benar-benar
     * muncul -- bukan cuma "tidak error", tapi genuinely ganti dari versi
     * flat lama.
     */
    public function test_empty_state_shows_positive_message_and_success_badge(): void
    {
        RateCard::create([
            'customer_id' => $this->customer->id, 'product_id' => null,
            'pricing_type_id' => PricingType::where('nama', 'Per Palet / Periode 30 Hari')->value('id'), 'tarif' => 150000, 'minimum' => 0, 'biaya_handling' => 0,
        ]);

        $response = $this->get(LaporanJatuhTempoPeriode::getUrl());

        $response->assertOk();
        $response->assertSee('Tidak ada cage yang belum ditagih bulan ini.');
        $response->assertSee('0 cage');
        // Empty state TIDAK boleh lagi <p> polos tanpa pembungkus --
        // pastikan ikon check hijau benar-benar dirender (blade-heroicons
        // compile ke <svg> mentah, nama "heroicon-o-check-circle" sendiri
        // TIDAK PERNAH muncul literal di HTML akhir -- cek warna style-nya
        // sebagai bukti ikon success yang benar yang dirender).
        $response->assertSee('rgb(var(--success-500))', false);
    }

    public function test_due_cages_show_in_card_with_colored_method_badge_and_count(): void
    {
        $cage = $this->makeCage(['tgl_masuk' => Carbon::parse('2026-05-04')]);
        RateCard::create([
            'customer_id' => $this->customer->id, 'product_id' => null,
            'pricing_type_id' => PricingType::where('nama', 'Per Palet / Periode 30 Hari')->value('id'), 'tarif' => 150000, 'minimum' => 0, 'biaya_handling' => 0,
        ]);

        $response = $this->get(LaporanJatuhTempoPeriode::getUrl());

        $response->assertOk();
        $response->assertSee($cage->cage_id);
        $response->assertSee('Per Palet / Periode 30 Hari');
        $response->assertSee('1 cage');
        // Bungkus <x-filament::section> harus benar-benar dipakai (bukan
        // <table> mentah tanpa kartu lagi seperti versi flat sebelumnya).
        $response->assertSee('fi-section', false);
    }

    /**
     * Regresi kelas bug yang sudah dua kali terjadi di sesi ini (x-data
     * scan input & @class/@style Laporan Okupansi): pastikan tidak ada
     * teks directive/class Tailwind mentah yang kebetulan tidak
     * ter-compile ikut bocor apa adanya ke HTML.
     */
    public function test_no_dead_tailwind_classes_or_raw_directive_text_leak_to_html(): void
    {
        RateCard::create([
            'customer_id' => $this->customer->id, 'product_id' => null,
            'pricing_type_id' => PricingType::where('nama', 'Per Palet / Periode 30 Hari')->value('id'), 'tarif' => 150000, 'minimum' => 0, 'biaya_handling' => 0,
        ]);

        $response = $this->get(LaporanJatuhTempoPeriode::getUrl());

        $response->assertOk();
        // hover:bg-gray-50 SENGAJA tidak dicek di sini -- itu dikonfirmasi
        // ADA di compiled CSS (dicek manual saat implementasi) dan
        // dipakai betulan di class hover baris tabel, bukan class mati.
        foreach (['hover:underline', 'uppercase tracking-wide', '@if(', '@class(', '@style('] as $deadPattern) {
            $response->assertDontSee($deadPattern, false);
        }
    }
}
