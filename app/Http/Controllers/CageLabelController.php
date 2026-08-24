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
    public function show(Cage $cage, BarcodeService $barcode): Response
    {
        $pdf = Pdf::loadView('pdf.label-cage', [
            'cage' => $cage->load('product'),
            'barcodeDataUri' => $barcode->toSvgDataUri($cage->barcode),
        ])->setPaper([0, 0, 283.46, 170.08]); // 100mm x 60mm dalam points

        return $pdf->stream("label-{$cage->cage_id}.pdf");
    }
}
