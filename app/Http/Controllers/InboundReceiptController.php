<?php

namespace App\Http\Controllers;

use App\Models\InboundOrder;
use App\Models\Setting;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/**
 * Cetak Tanda Terima (screen, prd.md §5.2 poin 5 & §14 "kertas kuning") —
 * dipanggil dari tombol "Cetak Tanda Terima" di InboundOrderResource.
 *
 * ⚠️ DRAFT — LAYOUT BELUM DIVERIFIKASI KE FORM FISIK ASLI. Dibuat atas
 * permintaan eksplisit user (2026-08-26) sebagai titik awal draft, BUKAN
 * karena sudah ada contoh fisik/scan form kuning yang dijanjikan
 * `AGENTS-developer-A.md` §4.9 & prd.md §14 ("Developer wajib minta contoh
 * fisik/scan form kuning & ungu sebelum mulai"). Isi kolom mengikuti data
 * yang lazim ada di tanda terima gudang cold storage (nama/kode item,
 * jumlah, berat, kondisi, tanda tangan serah-terima) berdasarkan
 * pengetahuan umum, BUKAN salinan dari form fisik pemilik yang sesungguhnya
 * — WAJIB direview & disesuaikan sebelum benar-benar dipakai cetak untuk
 * transaksi asli. Banner peringatan yang sama ditulis literal di dalam PDF
 * yang dihasilkan (lihat pdf.tanda-terima), supaya siapa pun yang
 * memegang cetakannya juga tahu ini belum final.
 */
class InboundReceiptController extends Controller
{
    public function show(InboundOrder $inboundOrder): Response
    {
        // Sama seperti CageLabelController/InvoicePrintController: route ini
        // cuma dilindungi middleware 'auth', jadi role ditambah di sini
        // sebagai lapis kedua (defense in depth), konsisten prd.md §4.
        abort_unless(auth()->user()?->role?->canAccessBackOffice() ?? false, 403);

        $data = [
            'order' => $inboundOrder->load(['customer', 'cages' => fn ($query) => $query->withInboundWeight()->with(['product', 'cageAsset'])]),
            'lembar' => Setting::current()->lembarFor('tanda_terima'),
        ];
        if (request()->boolean('preview')) {
            return response()->view('pdf.tanda-terima', $data)->header('Cache-Control', 'private, no-store');
        }
        $pdf = Pdf::loadView('pdf.tanda-terima', $data)->setPaper(config('print.paper'), 'portrait');

        return $pdf->stream("tanda-terima-{$inboundOrder->no}.pdf");
    }
}
