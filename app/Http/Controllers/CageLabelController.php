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
        // Ukuran diambil dari config('print.label.*') — satu sumber yang
        // sama dipakai juga oleh @page CSS di pdf.label-cage.blade.php,
        // supaya tidak ada dua angka hardcode yang bisa saling tidak sinkron
        // (AGENTS-developer-A.md §6: jangan hardcode margin di layout cetak).
        $widthPoints = config('print.label.width_mm') * self::MM_TO_POINTS;
        $heightPoints = config('print.label.height_mm') * self::MM_TO_POINTS;

        $pdf = Pdf::loadView('pdf.label-cage', [
            'cage' => $cage->load('product'),
            'barcodeDataUri' => $barcode->toSvgDataUri($cage->barcode),
        ])->setPaper([0, 0, $widthPoints, $heightPoints]);

        return $pdf->stream("label-{$cage->cage_id}.pdf");
    }
}
