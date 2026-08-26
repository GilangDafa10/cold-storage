<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/**
 * Cetak Invoice PDF A4 dengan kop perusahaan (screen 18, prd.md §5.6).
 * Endpoint biasa (bukan Filament), sama pola dengan CageLabelController
 * (Developer A) — pakai base template pdf.layout yang sama (config/print.php).
 */
class InvoicePrintController extends Controller
{
    public function show(Invoice $invoice): Response
    {
        $pdf = Pdf::loadView('pdf.invoice', [
            'invoice' => $invoice->load(['customer', 'lines']),
        ])->setPaper(config('print.paper'));

        return $pdf->stream("{$invoice->no}.pdf");
    }
}
