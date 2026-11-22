<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\ScanGateOut;
use App\Filament\Pages\ScanPick;
use App\Filament\Pages\ScanPutaway;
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
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Test untuk komponen shared <x-barcode-scan-input> yang sekarang mendukung
 * scan via kamera + QR code (tambahan dari HID scanner biasa).
 */
class BarcodeScanInputComponentTest extends TestCase
{
    use RefreshDatabase;

    public function test_component_renders_camera_controls_and_qr_script(): void
    {
        $html = Blade::render('<x-barcode-scan-input label="Scan test" />');

        $this->assertStringContainsString('Pakai kamera', $html);
        $this->assertStringContainsString('jsqr', strtolower($html));
        $this->assertStringContainsString('navigator.mediaDevices.getUserMedia', $html);
        $this->assertStringContainsString('enumerateDevices', $html);
        $this->assertStringContainsString('Ganti kamera belakang', $html);
        $this->assertStringContainsString('Ganti kamera depan', $html);
        $this->assertStringContainsString('Arahkan barcode/QR ke dalam kotak', $html);
        $this->assertStringContainsString('Memproses scan...', $html);
        $this->assertStringContainsString('Pilih dari galeri', $html);
        $this->assertStringContainsString('handleGalleryImage', $html);
        $this->assertStringContainsString('accept="image/*"', $html);
    }

    /**
     * Regresi: kamera dulu hanya memakai jsQR (QR saja) sehingga label
     * Code128 (label cage & lokasi rak) tidak pernah terbaca. Kamera dan
     * galeri sekarang lewat decodeCanvas() (BarcodeDetector -> ZXing ->
     * jsQR), bukan jsQR langsung.
     */
    public function test_camera_and_gallery_decode_code128_not_only_qr(): void
    {
        $html = Blade::render('<x-barcode-scan-input label="Scan test" />');

        // <script> ada di @push('scripts') (tidak ikut Blade::render) -- cek sumbernya.
        $this->assertStringContainsString('@zxing/library', file_get_contents(resource_path('views/components/barcode-scan-input.blade.php')));
        $this->assertStringContainsString('BarcodeDetector', $html);
        $this->assertStringContainsString("'code_128'", $html);
        $this->assertStringContainsString('BarcodeFormat.CODE_128', $html);
        $this->assertSame(2, substr_count($html, 'this.decodeCanvas('), 'kamera langsung + galeri harus sama-sama lewat decodeCanvas');
        $this->assertSame(1, substr_count($html, 'jsQR(imageData'), 'jsQR hanya boleh jadi cadangan terakhir di dalam decodeCanvas');
    }

    /**
     * Revisi B4 (spek 11.4): banner koneksi putus. Perilaku JS-nya sendiri
     * hanya bisa diuji manual di browser (matikan jaringan lalu scan) --
     * di sini yang dijaga: markup ada, semua jalur kirim lewat sendScan()
     * (Enter HID, kamera, galeri), nilai tertunda TIDAK dibiarkan di input,
     * dan konfirmasi dari event server.
     */
    public function test_offline_banner_and_single_send_path_exist(): void
    {
        $html = Blade::render('<x-barcode-scan-input label="Scan test" />');

        $this->assertStringContainsString('Koneksi terputus. Scan belum tersimpan.', $html);
        $this->assertStringContainsString('data-testid="banner-koneksi"', $html);
        $this->assertStringContainsString('@offline.window="offline = true"', $html);
        $this->assertStringContainsString('@online.window="offline = false"', $html);
        $this->assertSame(4, substr_count($html, 'this.sendScan(v);'), 'Enter HID + kamera + galeri + kirim ulang harus lewat sendScan()');
        $this->assertSame(1, substr_count($html, '$wire.scan(v);'), 'satu-satunya panggilan langsung ada di sendScan()');
        $this->assertStringContainsString('pendingScan', $html);
        $this->assertMatchesRegularExpression('/@scan-fed-back\.window="\s*confirmed\(\);/', $html, 'konfirmasi server membersihkan scan tertunda');
    }

    public function test_failed_send_resets_the_double_scan_guard_so_retry_is_not_blocked(): void
    {
        $html = Blade::render('<x-barcode-scan-input label="Scan test" />');

        $this->assertMatchesRegularExpression('/failScan\(v\) \{.*?this\.lastScanned = null;/s', $html);
    }

    public function test_hid_input_is_primary_and_camera_is_demoted_to_fallback(): void
    {
        // Review #1 3.7 (2026-09-02): input HID/ketik manual jadi cara
        // UTAMA (fokus otomatis, tampil sebagai elemen paling menonjol),
        // kamera diturunkan jadi opsi kecil bertanda "(cadangan)" -- bukan
        // tombol besar berwarna primer di paling atas seperti sebelumnya.
        // Kata "QR" SENGAJA dipertahankan (bukan diganti "Barcode") karena
        // label cage memang QR sejak T-8 (lihat komentar di blade-nya).
        $html = Blade::render('<x-barcode-scan-input label="Scan test" />');

        // '?.' ditambahkan 2026-09-08 (lihat test_scan_input_focus_calls_use_optional_chaining_...
        // di bawah) -- assertion ini diupdate supaya tetap match pola sumber saat ini.
        $this->assertStringContainsString('$refs.scanInput?.focus({ preventScroll: true })', $html);
        $this->assertStringContainsString('Pakai kamera (cadangan)', $html);
        $this->assertStringContainsString('Tutup kamera', $html);
        $this->assertStringContainsString('Pindai barcode/QR', $html);
        $this->assertStringContainsString('ketik kode lalu tekan Enter', $html);

        // Tombol kamera tidak lagi pakai styling tombol utama berwarna
        // (bg-primary-*) -- sekarang cuma teks kecil netral.
        $this->assertStringNotContainsString('bg-primary-50 px-3 py-2', $html);
    }

    /**
     * Review 2 O1 (2026-09-07): border/background/teks feedback
     * hijau/merah dulu pakai class Tailwind mentah (border-green-500,
     * bg-red-50, text-red-700, dst) yang TIDAK ADA sama sekali di
     * compiled CSS Filament (dicek literal ke public/css/filament/filament/app.css,
     * 0 match) -- jadi rgb(2,6,23)/hitam persis temuan reviewer, bukan
     * hijau/merah. Diganti inline style pakai CSS variable Filament.
     * Test ini assert langsung ke HTML yang dirender -- kalau ada yang
     * tanpa sadar balikin lagi ke class Tailwind mentah, test ini gagal.
     */
    public function test_error_status_renders_with_real_danger_color_not_dead_tailwind_class(): void
    {
        $html = Blade::render('<x-barcode-scan-input label="Scan test" status="error" message="Barcode tidak ditemukan" />');

        $this->assertStringContainsString('rgb(var(--danger-500))', $html);
        $this->assertStringContainsString('rgb(var(--danger-700))', $html);
        $this->assertStringNotContainsString('border-red-500', $html);
        $this->assertStringNotContainsString('bg-red-50', $html);
        $this->assertStringNotContainsString('text-red-700', $html);
    }

    public function test_success_status_renders_with_real_success_color_not_dead_tailwind_class(): void
    {
        $html = Blade::render('<x-barcode-scan-input label="Scan test" status="success" message="Cage tersimpan" />');

        $this->assertStringContainsString('rgb(var(--success-500))', $html);
        $this->assertStringContainsString('rgb(var(--success-700))', $html);
        $this->assertStringNotContainsString('border-green-500', $html);
        $this->assertStringNotContainsString('bg-green-50', $html);
        $this->assertStringNotContainsString('text-green-700', $html);
    }

    public function test_error_state_messages_do_not_use_dead_text_red_600_class(): void
    {
        // scanError & galleryError (elemen x-show, warnanya di-drive
        // Alpine bukan props Blade) -- pastikan sumbernya inline style,
        // bukan class Tailwind mentah lagi.
        $html = Blade::render('<x-barcode-scan-input label="Scan test" />');

        $this->assertStringNotContainsString('text-red-600', $html);
        // Muncul 2x: galleryError & scanError.
        $this->assertSame(2, substr_count($html, 'rgb(var(--danger-600))'));
    }

    /**
     * Review 2 O1: bunyi TIDAK pernah kedengaran walau beep() sudah ada
     * sejak Fase 0 -- akar masalahnya AudioContext baru dibuat SETELAH
     * request Livewire selesai (di luar user gesture asli), jadi lahir
     * "suspended" dan osc.start() diam tanpa error. Fix: AudioContext
     * dibuat+resume SEKALI, sinkron di dalam submit() (dipanggil
     * langsung dari @keydown.enter). Dites lewat pengecekan source JS
     * yang dirender -- bukti bahwa submit() memanggil ensureAudioContext()
     * SEBELUM $wire.scan(), bukan cuma di handler async belakangan.
     */
    public function test_audio_context_is_warmed_up_synchronously_inside_submit_before_wire_scan(): void
    {
        $html = Blade::render('<x-barcode-scan-input label="Scan test" />');

        $this->assertStringContainsString('ensureAudioContext', $html);

        $submitBody = preg_match('/submit\(el\)\s*\{(.*?)\n\s{8}\},/s', $html, $m) ? $m[1] : '';
        $this->assertNotSame('', $submitBody, 'Method submit(el) tidak ketemu di HTML yang dirender.');

        $ensurePos = strpos($submitBody, 'this.ensureAudioContext()');
        // Revisi B4: submit() kini mengirim lewat this.sendScan(v) (yang SINKRON
        // memanggil $wire.scan(v)) -- urutan yang dijaga tetap sama.
        $wireScanPos = strpos($submitBody, 'this.sendScan(v)');

        $this->assertNotFalse($ensurePos, 'submit() harus memanggil ensureAudioContext().');
        $this->assertNotFalse($wireScanPos, 'submit() harus mengirim lewat this.sendScan(v).');
        $this->assertLessThan($wireScanPos, $ensurePos, 'ensureAudioContext() harus dipanggil SEBELUM pengiriman scan -- supaya masih di dalam user gesture yang sama.');
    }

    /**
     * Insiden production 2026-09-08: komentar penjelasan panjang di
     * dalam atribut `x-data="{ ... }"` (JS `//` comment, BUKAN Blade
     * `{{-- --}}` yang selalu di-strip) memakai tanda kutip dua literal
     * ("suspended", "diam total") -- itu menutup atribut HTML x-data
     * LEBIH AWAL dari sudut pandang parser BROWSER (bukan Blade/PHP,
     * yang tidak pernah memprosesnya sebagai boundary apa pun). Efeknya
     * di production: Alpine gagal parse x-data SAMA SEKALI, semua state
     * (cameraOpen, scanning, dst) jadi undefined, dan sisa JS-nya bocor
     * sebagai teks halaman -- melumpuhkan Scan Putaway/Pick/Gate-Out
     * SEKALIGUS (komponen shared ini). Lolos tanpa ketahuan sebelumnya
     * karena SEMUA test lain di file ini pakai assertStringContainsString
     * -- substring itu tetap ada di HTML string APAPUN yang terjadi ke
     * attribute boundary-nya, jadi tidak pernah menjaring kelas bug ini.
     * Test ini beda: ekstrak ISI atribut x-data yang SESUNGGUHNYA
     * (sampai ke penutup asli), lalu pastikan TIDAK ADA kutip dua
     * literal di dalamnya sama sekali -- kalau ada satu saja, atribut
     * ini pasti sudah ke-truncate diam-diam persis kejadian di atas.
     */
    /**
     * Insiden production 2026-09-08 (kedua, ditemukan langsung setelah
     * fix pertama di atas di-deploy): @class(...)/@style(...) yang
     * mengatur warna border/background status (idle/success/error)
     * TERCETAK MENTAH sebagai teks di halaman -- bukan diproses jadi
     * atribut `class`/`style` sungguhan. Root cause: komentar penjelasan
     * yang DITAMBAHKAN sendiri untuk fix pertama di atas menulis contoh
     * literal "@if($status === 'error') dkk" -- Blade TIDAK tahu itu
     * cuma teks dalam komentar JS, `@if(` yang diikuti tanda kurung
     * buka PERSIS pola directive @if sungguhan, jadi Blade membuka blok
     *
     * @if beneran di titik itu dan baru menutupnya di @endif ASLI yang
     * jauh di bawah (punya blok `@if ($message)`) -- merusak parsing
     * SEMUA yang ada di antaranya, termasuk @class/@style. Test lama di
     * atas (test_error_status_renders_with_real_danger_color_not_dead_tailwind_class
     * dkk) TIDAK menjaring ini karena cuma assertStringContainsString --
     * substring 'rgb(var(--danger-500))' tetap match walau @style-nya
     * literal bocor tanpa terproses SAMA SEKALI (radang array sumber PHP
     * kebetulan MEMANG mengandung teks itu apa adanya). Test ini
     * menambah pengecekan yang sebelumnya tidak ada: pastikan warna
     * status SALING EKSKLUSIF (danger TIDAK muncul saat idle/success),
     * dan pastikan teks directive mentah ('@class(', '@style(') tidak
     * pernah ikut ke keluaran HTML sama sekali.
     */
    public function test_status_colors_are_conditionally_applied_not_leaked_as_literal_directive_text(): void
    {
        $idle = Blade::render('<x-barcode-scan-input label="Scan test" status="idle" />');
        $success = Blade::render('<x-barcode-scan-input label="Scan test" status="success" message="ok" />');
        $error = Blade::render('<x-barcode-scan-input label="Scan test" status="error" message="gagal" />');

        foreach (['@class(', '@style('] as $rawDirective) {
            $this->assertStringNotContainsString($rawDirective, $idle, "Teks directive mentah \"{$rawDirective}\" bocor ke HTML -- @class/@style gagal diproses Blade.");
            $this->assertStringNotContainsString($rawDirective, $success, "Teks directive mentah \"{$rawDirective}\" bocor ke HTML -- @class/@style gagal diproses Blade.");
            $this->assertStringNotContainsString($rawDirective, $error, "Teks directive mentah \"{$rawDirective}\" bocor ke HTML -- @class/@style gagal diproses Blade.");
        }

        $this->assertStringNotContainsString('rgb(var(--danger-500))', $idle, 'Status idle TIDAK boleh kebawa warna danger.');
        $this->assertStringNotContainsString('rgb(var(--success-500))', $idle, 'Status idle TIDAK boleh kebawa warna success.');

        $this->assertStringContainsString('rgb(var(--success-500))', $success);
        $this->assertStringNotContainsString('rgb(var(--danger-500))', $success, 'Status success TIDAK boleh kebawa warna danger.');

        $this->assertStringContainsString('rgb(var(--danger-500))', $error);
        $this->assertStringNotContainsString('rgb(var(--success-500))', $error, 'Status error TIDAK boleh kebawa warna success.');
    }

    public function test_x_data_attribute_contains_no_literal_double_quotes_that_would_truncate_it(): void
    {
        $html = Blade::render('<x-barcode-scan-input label="Scan test" />');

        $matched = preg_match('/x-data="(.*?)"\s*\n\s*@scan-fed-back\.window="/s', $html, $m);
        $this->assertSame(1, $matched, 'Tidak nemu batas atribut x-data yang diharapkan di HTML yang dirender -- markup-nya mungkin sudah berubah struktur, sesuaikan pattern test ini.');

        $this->assertStringNotContainsString(
            '"',
            $m[1],
            'Ada kutip dua literal DI DALAM isi atribut x-data -- ini akan menutup atribut lebih awal dari sudut pandang parser HTML browser (bukan Blade), merusak parsing Alpine total. Pakai kutip satu di komentar/string JS di dalam x-data, bukan kutip dua.'
        );
    }

    /**
     * Temuan live-test production 2026-09-08 (setelah dua bug x-data di
     * atas beres): saat step Livewire component pemanggil berganti (mis.
     * Scan Pick dari scan cage -> confirm-dus), elemen x-ref="scanInput"
     * ini bisa lenyap dari DOM SEBELUM setTimeout/$nextTick yang
     * dijadwalkan dari step sebelumnya sempat jalan -- `.focus()` di
     * `undefined` melempar TypeError yang tidak menggagalkan scan (request
     * Livewire-nya sendiri sudah selesai duluan) tapi mengotori console
     * dan bisa menyamarkan error JS lain yang genuinely penting. Fix:
     * optional chaining (`?.focus()`) di SEMUA titik yang memanggil
     * .focus() pada ref ini. Test ini pastikan tidak ada satu pun
     * `$refs.scanInput.focus()`/`this.$refs.scanInput.focus()` TANPA `?.`
     * yang lolos lagi ke source-nya.
     */
    public function test_scan_input_focus_calls_use_optional_chaining_to_survive_step_changes(): void
    {
        $html = Blade::render('<x-barcode-scan-input label="Scan test" />');

        $this->assertStringNotContainsString('$refs.scanInput.focus()', $html, 'Pemanggilan .focus() pada $refs.scanInput HARUS pakai optional chaining ($refs.scanInput?.focus()) -- elemen ini bisa lenyap dari DOM saat step Livewire component pemanggil berganti.');

        // Pastikan varian yang BENAR (dengan ?.) memang ada -- bukti test
        // ini sungguhan menguji sesuatu, bukan false-positive karena
        // pola lama sudah tidak ada sama sekali di manapun.
        $this->assertStringContainsString('$refs.scanInput?.focus({ preventScroll: true })', $html);
    }

    /**
     * Review 3 P9 (2026-09-08): reviewer scan barcode SEGERA setelah
     * halaman Scan Putaway dibuka -- diam total (tidak sukses, tidak
     * error), barcode yang sama persis langsung berhasil begitu diulang
     * setelah halaman "hangat". Dugaan: karakter yang diketik hilang
     * sebelum Alpine/Livewire selesai terpasang. WAJIB diuji ulang
     * dengan scanner HID fisik (di luar cakupan test otomatis ini) --
     * test di sini pastikan JARING PENGAMANNYA (tangkap keydown global
     * & putar ulang lewat submit() begitu Enter terdeteksi) benar-benar
     * ada di source yang dirender & terhubung ke alur submit() yang
     * SAMA (bukan jalur terpisah yang bisa divergen).
     */
    public function test_early_keystrokes_before_focus_lands_are_captured_and_replayed_via_submit(): void
    {
        $html = Blade::render('<x-barcode-scan-input label="Scan test" />');

        $this->assertStringContainsString('startEarlyKeyCapture', $html);
        $this->assertStringContainsString("document.addEventListener('keydown'", $html);
        $this->assertStringContainsString("e.key === 'Enter'", $html);
        $this->assertStringContainsString('this.submit(this.$refs.scanInput)', $html, 'Buffer awal harus diputar ulang lewat submit() yang SAMA dengan alur normal -- bukan logic terpisah yang bisa divergen (lewatkan guard dobel-scan/AudioContext).');

        // init() Alpine WAJIB memanggil startEarlyKeyCapture() -- jaring
        // pengaman ini harus aktif dari saat komponen pertama kali
        // di-init, bukan menunggu trigger lain.
        $initMatched = preg_match('/init\(\)\s*\{([^}]*)\}/s', $html, $m);
        $this->assertSame(1, $initMatched, 'Method init() tidak ketemu di HTML yang dirender.');
        $this->assertStringContainsString('this.startEarlyKeyCapture()', $m[1]);

        // Listener tidak boleh nempel selamanya -- ada mekanisme lepas
        // (begitu fokus resmi mendarat, ATAU timeout jaga-jaga).
        $this->assertStringContainsString('stopEarlyKeyCapture', $html);
        $this->assertStringContainsString('removeEventListener', $html);
    }

    public function test_qr_value_is_accepted_by_scan_putaway(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $location = Location::create(['kode' => 'A-01-1', 'chamber' => 'A', 'baris' => '01', 'level' => '1']);
        $cageAsset = CageAsset::create(['kode' => 'CG-TEST-0001', 'barcode' => 'CG-TEST-0001', 'pallet_type_id' => $pallet->id]);

        $cage = Cage::create([
            'cage_asset_id' => $cageAsset->id, 'inbound_id' => $order->id,
            'product_id' => $product->id, 'customer_id' => $customer->id,
            'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'pallet_type_id' => $pallet->id,
            'gross_kg' => 220, 'tare_kg' => 20, 'net_kg' => 200, 'lot_no' => 'LOT1',
            'status' => CageStatus::PENDING, 'stock_status' => 'Normal', 'tgl_masuk' => now()->toDateString(),
        ]);

        // Simulasikan hasil scan QR = isi barcode/cage_id persis.
        Livewire::test(ScanPutaway::class)
            ->call('scan', 'CG-TEST-0001')
            ->assertSet('step', 'location')
            ->call('scan', $location->kode)
            ->assertSet('step', 'confirm')->call('savePutaway')
            ->assertSet('step', 'cage');

        $cage->refresh();
        $this->assertEquals(CageStatus::STORED, $cage->status);
        $this->assertEquals($location->id, $cage->location_id);
    }

    public function test_qr_value_is_accepted_by_scan_pick(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus', 'berat_per_dus' => 20]);
        $pallet = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $inbound = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $location = Location::create(['kode' => 'A-01-1', 'chamber' => 'A', 'baris' => '01', 'level' => '1']);
        $cageAsset = CageAsset::create(['kode' => 'CG-TEST-0001', 'barcode' => 'CG-TEST-0001', 'pallet_type_id' => $pallet->id]);

        $cage = Cage::create([
            'cage_asset_id' => $cageAsset->id, 'inbound_id' => $inbound->id,
            'product_id' => $product->id, 'customer_id' => $customer->id,
            'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'pallet_type_id' => $pallet->id,
            'gross_kg' => 220, 'tare_kg' => 20, 'net_kg' => 200, 'lot_no' => 'LOT1',
            'status' => CageStatus::STORED, 'stock_status' => 'Normal', 'tgl_masuk' => now()->toDateString(),
            'location_id' => $location->id,
        ]);

        $outbound = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now(), 'no' => 'OUT-TEST-0001', 'status' => 'proses']);
        $line = OutboundLine::create(['outbound_id' => $outbound->id, 'product_id' => $product->id, 'qty_diminta' => 10, 'uom' => 'dus']);
        $pick = Pick::create(['outbound_id' => $outbound->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 10]);

        Livewire::test(ScanPick::class)
            ->call('scan', 'CG-TEST-0001')
            ->assertSet('step', 'confirm-dus')
            ->call('confirmDus')->call('savePick')
            ->assertSet('step', 'cage');

        $pick->refresh();
        $this->assertNotNull($pick->picked_at);
        $cage->refresh();
        $this->assertEquals(CageStatus::PICKED, $cage->status);
    }

    public function test_qr_value_is_accepted_by_scan_gate_out(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus', 'berat_per_dus' => 20]);
        $pallet = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $inbound = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $location = Location::create(['kode' => 'A-01-1', 'chamber' => 'A', 'baris' => '01', 'level' => '1']);
        $cageAsset = CageAsset::create(['kode' => 'CG-TEST-0001', 'barcode' => 'CG-TEST-0001', 'pallet_type_id' => $pallet->id]);

        $cage = Cage::create([
            'cage_asset_id' => $cageAsset->id, 'inbound_id' => $inbound->id,
            'product_id' => $product->id, 'customer_id' => $customer->id,
            'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'pallet_type_id' => $pallet->id,
            'gross_kg' => 220, 'tare_kg' => 20, 'net_kg' => 200, 'lot_no' => 'LOT1',
            'status' => CageStatus::PICKED, 'stock_status' => 'Normal', 'tgl_masuk' => now()->toDateString(),
            'location_id' => $location->id,
        ]);

        $outbound = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now(), 'no' => 'OUT-TEST-0001', 'status' => 'proses']);
        $line = OutboundLine::create(['outbound_id' => $outbound->id, 'product_id' => $product->id, 'qty_diminta' => 10, 'uom' => 'dus']);
        $pick = Pick::create([
            'outbound_id' => $outbound->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 10,
            'dus_aktual' => 10, 'net_kg_keluar' => 200, 'picked_at' => now(),
        ]);

        Livewire::test(ScanGateOut::class)
            ->call('scan', 'CG-TEST-0001')->set('exitReason', 'Koreksi transaksi lama')->call('confirmExit')
            ->assertSet('status', 'success');

        $cage->refresh();
        $this->assertEquals(CageStatus::OUT, $cage->status);
        $this->assertNull($cage->location_id);
    }
}
