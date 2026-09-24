<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Setting;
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
        // Defense in depth, sama pola dengan CageLabelController — route
        // ini cuma cek `auth` di routes/web.php.
        abort_unless(auth()->user()?->role?->canAccessBackOffice() ?? false, 403);

        $pdf = Pdf::loadView('pdf.invoice', [
            'invoice' => $invoice->load(['customer', 'lines']),
            'lembar' => Setting::current()->lembarFor('invoice'),
        ])
            ->setPaper(config('print.paper'))
            ->setOptions([
                'margin-top' => config('print.margin.top'),
                'margin-right' => config('print.margin.right'),
                'margin-bottom' => config('print.margin.bottom'),
                'margin-left' => config('print.margin.left'),
            ]);

        return $pdf->stream("{$invoice->no}.pdf");
    }
}
