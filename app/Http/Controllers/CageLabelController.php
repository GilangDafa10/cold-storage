<?php

namespace App\Http\Controllers;

use App\Models\Cage;
use App\Services\BarcodeService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/**
 * Cetak Label Cage (screen 11, prd.md §5.7) — dipanggil dari tombol "Cetak
 * Label" di Penimbangan (App\Filament\Pages\Penimbangan) begitu satu cage
 * selesai dibuat. Endpoint biasa (bukan Filament), sesuai
 * AGENTS-developer-A.md §8 tabel command (Controller non-Filament).
 */
class CageLabelController extends Controller
{
    /** 1mm = 2.8346 points (satuan yang dipakai dompdf setPaper). */
    private const MM_TO_POINTS = 2.8346;

    public function show(Cage $cage, BarcodeService $barcode): Response
    {
        // prd.md §4: layar Inbound/Penimbangan (asal tombol ini) dibatasi
        // ke Admin/Supervisor — route ini cuma cek `auth`, jadi role
        // ditambah di sini sebagai lapis kedua (defense in depth).
        abort_unless(auth()->user()?->role?->canAccessBackOffice() ?? false, 403);

        // dompdf CUMA bawa font bawaan (DejaVu Sans dkk) -- tidak bisa akses
        // Google Fonts seperti browser biasa. Font "Anton" (bold condensed,
        // dipakai nama customer & angka besar) didaftarkan manual di sini
        // supaya hasil PDF beneran pakai font yang sama dengan mockup HTML
        // yang sudah disetujui pemilik, bukan fallback DejaVu Sans yang
        // terlihat beda jauh (ketauan sungguhan dari perbandingan pemilik
        // antara hasil live vs mockup — bukan asumsi). registerFont()
        // idempotent (dompdf skip kalau sudah pernah didaftarkan dengan
        // hash file yang sama), aman dipanggil tiap request. Diambil dari
        // instance Dompdf yang sudah di-resolve facade -- FontMetrics tidak
        // bisa di-resolve langsung dari container (constructor-nya wajib
        // Canvas yang baru ada setelah Dompdf sendiri dibuat).
        Pdf::getDomPDF()->getFontMetrics()->registerFont(
            ['family' => 'Anton', 'weight' => 'normal', 'style' => 'normal'],
            resource_path('fonts/Anton-Regular.ttf'),
        );

        // Ukuran diambil dari config('print.label.*') — satu sumber yang
        // sama dipakai juga oleh @page CSS di pdf.label-cage.blade.php,
        // supaya tidak ada dua angka hardcode yang bisa saling tidak sinkron
        // (AGENTS-developer-A.md §6: jangan hardcode margin di layout cetak).
        $widthPoints = config('print.label.width_mm') * self::MM_TO_POINTS;
        $heightPoints = config('print.label.height_mm') * self::MM_TO_POINTS;

        $cage->load(['product', 'customer', 'inboundOrder']);

        [$cagePosition, $cageTotal] = $cage->positionAmongInboundSiblings();

        $pdf = Pdf::loadView('pdf.label-cage', [
            'cage' => $cage,
            // Deviasi sadar dari prd.md §6 (Code128) ke QR, atas permintaan
            // eksplisit pemilik proyek — lihat catatan keputusan &
            // implikasi hardware scanner di PROGRESS.md / BarcodeService.
            'qrDataUri' => $barcode->toQrSvgDataUri($cage->barcode, 220),
            'cagePosition' => $cagePosition,
            'cageTotal' => $cageTotal,
        ])->setPaper([0, 0, $widthPoints, $heightPoints]);

        return $pdf->stream("label-{$cage->cage_id}.pdf");
    }
}
