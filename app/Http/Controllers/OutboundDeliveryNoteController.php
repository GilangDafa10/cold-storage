<?php

namespace App\Http\Controllers;

use App\Models\OutboundOrder;
use App\Models\Setting;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/**
 * Cetak Surat Jalan (screen, prd.md §5.4/§14 "kertas ungu") — dipanggil
 * dari tombol "Cetak Surat Jalan" di OutboundOrderResource.
 *
 * ⚠️ DRAFT — LAYOUT BELUM DIVERIFIKASI KE FORM FISIK ASLI. Dibuat atas
 * permintaan eksplisit user (2026-08-26) sebagai titik awal draft, BUKAN
 * karena sudah ada contoh fisik/scan form ungu yang dijanjikan
 * `AGENTS-developer-B.md` §4.9/§12 & prd.md §14 ("Developer wajib minta
 * contoh fisik/scan form kuning & ungu sebelum mulai"). Isi kolom mengikuti
 * data yang lazim ada di surat jalan gudang cold storage (barang, jumlah,
 * berat, tujuan, kendaraan, tanda tangan serah-terima) berdasarkan
 * pengetahuan umum, BUKAN salinan dari form fisik pemilik yang sesungguhnya
 * — WAJIB direview & disesuaikan sebelum benar-benar dipakai cetak untuk
 * transaksi asli. Banner peringatan yang sama ditulis literal di dalam PDF
 * yang dihasilkan (lihat pdf.surat-jalan), supaya siapa pun yang memegang
 * cetakannya juga tahu ini belum final. Pola & alasan sama persis dengan
 * InboundReceiptController (Developer A, Tanda Terima) yang lebih dulu
 * dibuat dengan cara yang sama.
 */
class OutboundDeliveryNoteController extends Controller
{
    public function show(OutboundOrder $outboundOrder): Response
    {
        // Sama seperti CageLabelController/InvoicePrintController: route ini
        // cuma dilindungi middleware 'auth', jadi role ditambah di sini
        // sebagai lapis kedua (defense in depth), konsisten prd.md §4.
        abort_unless(auth()->user()?->role?->canAccessBackOffice() ?? false, 403);
        abort_if($outboundOrder->isQuickLoadOpen(), 409, 'Selesaikan muatan truk sebelum mencetak surat jalan.');

        $data = [
            'order' => $outboundOrder->load([
                'customer',
                'picks' => fn ($query) => $query->whereNotNull('picked_at')->when($outboundOrder->dock_finalization, fn ($q) => $q->whereNotNull('gateout_at'))->with(['cage', 'outboundLine.product']),
            ]),
            'lembar' => Setting::current()->lembarFor('surat_jalan'),
        ];
        if (request()->boolean('preview')) {
            return response()->view('pdf.surat-jalan', $data)->header('Cache-Control', 'private, no-store');
        }
        $pdf = Pdf::loadView('pdf.surat-jalan', $data)
            ->setPaper(config('print.paper'), 'portrait')
            ->setOptions([
                'margin-top' => config('print.margin.top'),
                'margin-right' => config('print.margin.right'),
                'margin-bottom' => config('print.margin.bottom'),
                'margin-left' => config('print.margin.left'),
            ]);

        return $pdf->stream("surat-jalan-{$outboundOrder->no}.pdf");
    }
}
