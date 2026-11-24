<?php

use App\Http\Controllers\CageAssetLabelController;
use App\Http\Controllers\InboundCageLabelController;
use App\Http\Controllers\InboundReceiptController;
use App\Http\Controllers\InvoicePrintController;
use App\Http\Controllers\LocationLabelController;
use App\Http\Controllers\OutboundDeliveryNoteController;
use App\Http\Controllers\PdaController;
use App\Http\Controllers\RolePortalController;
use App\Http\Controllers\SessionStatusController;
use App\Http\Middleware\EnsurePdaDevice;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Route;

Route::prefix('cold-storage')->group(function () {
    Route::get('/session-status', SessionStatusController::class)->name('session-status');
    Route::get('/{portal}', [RolePortalController::class, 'show'])
        ->whereIn('portal', ['supervisor', 'forklift', 'gate'])->name('role-portal');
    Route::post('/{portal}/login', [RolePortalController::class, 'authenticate'])
        ->whereIn('portal', ['supervisor', 'admin', 'forklift', 'gate'])->middleware('throttle:60,1')->name('role-portal.login');
    Route::post('/{portal}/switch', [RolePortalController::class, 'switchAccount'])
        ->whereIn('portal', ['supervisor', 'admin', 'forklift', 'gate'])->name('role-portal.switch');
});

Route::prefix('cold-storage/pda')->group(function () {
    Route::get('/login', [PdaController::class, 'login'])->name('pda.login');
    Route::get('/password', [PdaController::class, 'passwordLogin'])->name('pda.password');
    Route::post('/login', [PdaController::class, 'authenticatePin'])->middleware('throttle:60,1')->name('pda.pin');
    Route::get('/workspace', [PdaController::class, 'workspace'])->name('pda.workspace');
    Route::get('/menus/{menu}', [PdaController::class, 'menu'])->whereIn('menu', ['putaway', 'move'])->middleware(EnsurePdaDevice::class)->name('pda.menu');
    Route::get('/sw.js', [PdaController::class, 'worker'])->name('pda.worker');
    Route::get('/api', [PdaController::class, 'api'])->middleware('throttle:120,1');
    Route::post('/api/{action}', [PdaController::class, 'api'])->whereIn('action', ['activity', 'scan-identity', 'claim', 'report-claim', 'sync', 'release', 'report', 'handover', 'device-release', 'putaway-claim', 'putaway-sync', 'putaway-cancel'])->middleware('throttle:120,1');
});

Route::get('/', function () {
    return view('welcome');
});

// Semua route "biasa" (bukan Filament panel, bukan Livewire internal) wajib
// didaftarkan DI BAWAH prefix subpath deployment ini juga -- nginx meneruskan
// path /cold-storage/... apa adanya ke app (lihat AppServiceProvider &
// PROGRESS.md Fase 0), jadi route yang didaftarkan tanpa prefix ini TIDAK
// AKAN PERNAH cocok di production sama sekali (404), walau lolos test (test
// sengaja pakai APP_URL bare root, lihat phpunit.xml). Ditemukan sebagai bug
// produksi nyata pada CageLabelController (sudah live di server sebelum
// prefix ini ditambahkan) saat menambah InvoicePrintController -- bukan
// spekulasi, sudah diverifikasi langsung 404 di https://intern.getcore.id.
$basePath = rtrim((string) parse_url((string) config('app.url'), PHP_URL_PATH), '/');

// Review #1 T-10 (2026-08-31): `cold-storage/admin/login` jalan, tapi
// `cold-storage/login` dan bare `cold-storage` 404 -- panel Filament
// didaftarkan di path 'cold-storage/admin' (AdminPanelProvider::path(),
// literal hardcode, TIDAK diturunkan dari $basePath di atas -- itu konsep
// beda, $basePath dari APP_URL cuma dipakai buat prefix rute web.php biasa
// supaya cocok subpath yang diteruskan nginx production). Dua URL pendek
// yang wajar diketik/dibookmark user itu tidak pernah otomatis kena.
// Cuma tambah redirect -- SENGAJA TIDAK mengubah path panel itu sendiri
// (blast radius terlalu besar, mengubah SEMUA URL admin yang sudah
// dipakai/di-bookmark). Dites lewat literal 'cold-storage' (bukan lewat
// $basePath) supaya jalan di local/test JUGA, bukan cuma production --
// path panel tetap 'cold-storage/admin' di semua environment.
// User lapor (2026-09-08): buka bare `cold-storage` malah mendarat di
// `cold-storage/admin/login`, padahal maunya `cold-storage/login` (tanpa
// "admin"). Root cause: route bare ini ditulis di T-10 (2026-08-31),
// SEBELUM revisi 2026-09-04 di bawah menambahkan `cold-storage/login`
// sebagai halaman login sungguhan -- redirect guest di sini tidak pernah
// diupdate ikut menunjuk ke situ, masih ke route asli Filament
// (`filament.admin.auth.login`, path `cold-storage/admin/login`).
Route::get('cold-storage', function () {
    return redirect(auth()->check()
        ? auth()->user()->role->landingUrl()
        : 'cold-storage/login');
});

// Revisi (2026-09-04, user: "buat loginnya km set ke .../cold-storage/login
// langsung aja gausah admin/login"): sebelumnya (T-10 di atas) ini cuma
// REDIRECT 302 ke `cold-storage/admin/login` -- address bar browser
// akhirnya tetap pindah ke URL yang ada "admin"-nya, persis yang user
// tidak mau. Diganti jadi route SUNGGUHAN yang me-render halaman login
// Filament yang sama persis, langsung di URL ini -- bukan pindah halaman.
//
// Path panel itu sendiri (AdminPanelProvider::path()) SENGAJA TETAP
// 'cold-storage/admin' (tidak diubah, alasan sama dengan T-10 di atas --
// blast radius mengubah SEMUA URL admin yang sudah dipakai/di-bookmark).
// Route ini cuma DAFTAR KEDUA yang menunjuk ke Livewire page CLASS yang
// SAMA (`$panel->getLoginRouteAction()`, bukan class literal ditulis
// ulang di sini -- satu sumber kebenaran, ikut apa pun action login yang
// dikonfigurasi di panel), dengan middleware stack PERSIS SAMA
// (`$panel->getMiddleware()`, termasuk `panel:admin` yang menentukan
// konteks panel Filament aktif -- lihat Filament\Http\Middleware\SetUpPanel
// & Panel\Concerns\HasMiddleware::getMiddleware()). Route asli Filament
// sendiri (nama `filament.admin.auth.login`, di `cold-storage/admin/login`)
// TIDAK disentuh/dihapus -- tetap terdaftar seperti biasa, dipakai semua
// pemanggilan route() ke nama itu di internal Filament (redirect
// "belum login" dari middleware Authenticate, dst.), cuma sekarang ada
// DUA URL yang sama-sama valid untuk halaman yang sama.
//
// Filament::getPanel('admin') aman dipanggil di sini (bukan asumsi) --
// dicek langsung: panel providers (`AdminPanelProvider::register()`,
// bagian dari `PanelProvider` dasar) sudah mendaftarkan Panel ke
// `PanelRegistry` di fase register() SEBELUM Laravel memuat routes/web.php
// (route loading di Laravel 11 terjadi di fase boot lewat
// `ApplicationBuilder::withRouting()`, SETELAH semua provider register()
// jalan) -- diverifikasi dengan `php artisan route:list` & test HTTP
// sungguhan, bukan ditebak.
Route::get(
    'cold-storage/login',
    Filament::getPanel('admin')->getLoginRouteAction()
)->middleware(Filament::getPanel('admin')->getMiddleware())->name('cold-storage.login');

Route::prefix($basePath)->group(function () {
    Route::middleware('auth')->get('/inbound-cages/{cage}/label', [InboundCageLabelController::class, 'show'])->name('inbound-cages.label');
    // Cetak Label Cage Asset (screen 11, revisi P0 Item 1 & 2, 2026-09-22)
    // — sekarang dipanggil dari App\Filament\Resources\CageAssetResource
    // (registrasi/reprint tunggal, atau generate massal), BUKAN lagi dari
    // Penimbangan (label dicetak sekali saat aset dibuat, bukan tiap
    // inbound). Butuh login (guard 'web', sama dengan panel Filament
    // admin) supaya tidak bisa diakses publik lewat tebak-tebak URL.
    Route::middleware('auth')->get('/cage-assets/{cageAsset}/label', [CageAssetLabelController::class, 'show'])
        ->name('cage-assets.label');
    Route::middleware('auth')->get('/cage-assets/label/batch', [CageAssetLabelController::class, 'batch'])
        ->name('cage-assets.label-batch');

    // Cetak Label Barcode Lokasi Rak (revisi P3-8) -- di DALAM grup prefix.
    Route::middleware('auth')->get('/locations/{location}/label', [LocationLabelController::class, 'show'])
        ->name('locations.label');
    Route::middleware('auth')->get('/locations/label/batch', [LocationLabelController::class, 'batch'])
        ->name('locations.label-batch');

    // Cetak Invoice PDF (screen 18) — dipanggil dari App\Filament\Resources\InvoiceResource.
    Route::middleware('auth')->get('/invoices/{invoice}/print', [InvoicePrintController::class, 'show'])
        ->name('invoices.print');

    // Cetak Tanda Terima (prd.md §5.2/§14) — DRAFT, lihat komentar di
    // InboundReceiptController untuk kenapa (belum ada contoh fisik).
    Route::middleware('auth')->get('/inbound-orders/{inboundOrder}/receipt', [InboundReceiptController::class, 'show'])
        ->name('inbound-orders.receipt');

    // Cetak Surat Jalan (prd.md §5.4/§14) — DRAFT, lihat komentar di
    // OutboundDeliveryNoteController untuk kenapa (belum ada contoh fisik).
    // Review #1 3.6 (2026-09-02): path & nama route diganti dari
    // 'surat-jalan' (Indonesia) ke 'delivery-note' (Inggris) supaya
    // konsisten dengan 'receipt' di atas -- URL Inggris, teks layar & isi
    // dokumennya sendiri tetap Indonesia (cuma path yang berubah). URL
    // lama tetap jalan lewat redirect di bawah, tidak langsung 404 buat
    // siapa pun yang sudah simpan/cetak link lama.
    Route::middleware('auth')->get('/outbound-orders/{outboundOrder}/delivery-note', [OutboundDeliveryNoteController::class, 'show'])
        ->name('outbound-orders.delivery-note');

    Route::get('/outbound-orders/{outboundOrder}/surat-jalan', fn ($outboundOrder) => redirect()->route('outbound-orders.delivery-note', $outboundOrder));
});

// Review #1 3.6: layar admin custom (Penimbangan, Laporan-laporan,
// Pengaturan, Log Aktivitas, dst) dulu punya slug URL Indonesia --
// diganti Inggris (lihat masing-masing $slug di app/Filament/Pages/*),
// teks yang dilihat user (judul, menu) TETAP Indonesia, cuma URL-nya
// yang berubah. Redirect dari slug lama supaya bookmark/link lama tetap
// jalan, pola sama dengan T-10 di atas (literal 'cold-storage/admin',
// bukan $basePath, supaya jalan di semua environment -- path panel
// Filament memang hardcode sama di semua environment, lihat T-10).
foreach ([
    'laporan-aging-stock' => 'aging-stock-report',
    'laporan-inbound' => 'inbound-report',
    'laporan-movement-log' => 'movement-log',
    'laporan-okupansi' => 'occupancy-report',
    'laporan-outbound' => 'outbound-report',
    'laporan-stock-by-location' => 'stock-by-location-report',
    'laporan-jatuh-tempo-periode' => 'billing-period-due',
    'pengaturan' => 'settings',
    'log-aktivitas' => 'activity-log',
] as $oldSlug => $newSlug) {
    Route::get("cold-storage/admin/{$oldSlug}", fn () => redirect("cold-storage/admin/{$newSlug}"));
}

// Epic 1 (2026-10-13): Penimbangan bukan sekadar berganti nama, tetapi
// sudah menyatu ke workspace Inbound Order. Bookmark slug Indonesia lama
// langsung menuju daftar order; slug Inggris lama dialihkan oleh Page-nya.
Route::get('cold-storage/admin/penimbangan', fn () => redirect('cold-storage/admin/inbound-orders'));

// Review 2 Y13 (2026-09-07): 3 halaman di atas DIHAPUS total (Cetak
// Label Cage digabung ke Daftar Cage; Overview Laporan & Overview
// lainnya dihapus, tidak ada penggantinya yang persis) -- bookmark lama
// ke slug-slug ini diarahkan ke tujuan yang paling masuk akal sekarang,
// bukan 404 mentah. Beda dari redirect di atas (rename slug, tujuan
// selalu ada) -- ini redirect ke halaman PENGGANTI, bukan halaman yang
// sama dengan nama baru.
foreach ([
    'cetak-label-cage' => 'cages', // fungsinya sudah ada di Daftar Cage (CageResource)
    'cage-labels' => 'cages', // slug Inggrisnya juga, sama alasan
    'laporan-overview' => 'stock-by-location-report', // Laporan sekarang 1 pintu masuk (tab), bukan hub Overview
    'reports-overview' => 'stock-by-location-report',
    'inbound-overview' => '', 'putaway-overview' => '', 'outbound-overview' => '',
    'invoicing-overview' => '', 'master-data-overview' => '',
] as $oldSlug => $newSlug) {
    Route::get("cold-storage/admin/{$oldSlug}", fn () => redirect($newSlug === '' ? 'cold-storage/admin/home' : "cold-storage/admin/{$newSlug}"));
}
