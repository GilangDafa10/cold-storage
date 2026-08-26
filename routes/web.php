<?php

use App\Http\Controllers\CageLabelController;
use App\Http\Controllers\InboundReceiptController;
use App\Http\Controllers\InvoicePrintController;
use App\Http\Controllers\OutboundDeliveryNoteController;
use Illuminate\Support\Facades\Route;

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

Route::prefix($basePath)->group(function () {
    // Cetak Label Cage (screen 11) — dipanggil dari App\Filament\Pages\Penimbangan.
    // Butuh login (guard 'web', sama dengan panel Filament admin) supaya tidak
    // bisa diakses publik lewat tebak-tebak URL Cage ID.
    Route::middleware('auth')->get('/cages/{cage}/label', [CageLabelController::class, 'show'])
        ->name('cages.label');

    // Cetak Invoice PDF (screen 18) — dipanggil dari App\Filament\Resources\InvoiceResource.
    Route::middleware('auth')->get('/invoices/{invoice}/print', [InvoicePrintController::class, 'show'])
        ->name('invoices.print');

    // Cetak Tanda Terima (prd.md §5.2/§14) — DRAFT, lihat komentar di
    // InboundReceiptController untuk kenapa (belum ada contoh fisik).
    Route::middleware('auth')->get('/inbound-orders/{inboundOrder}/receipt', [InboundReceiptController::class, 'show'])
        ->name('inbound-orders.receipt');

    // Cetak Surat Jalan (prd.md §5.4/§14) — DRAFT, lihat komentar di
    // OutboundDeliveryNoteController untuk kenapa (belum ada contoh fisik).
    Route::middleware('auth')->get('/outbound-orders/{outboundOrder}/surat-jalan', [OutboundDeliveryNoteController::class, 'show'])
        ->name('outbound-orders.surat-jalan');
});
