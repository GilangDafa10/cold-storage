<?php

namespace App\Http\Controllers;

use App\Models\CageAsset;
use App\Services\BarcodeService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/**
 * Cetak Label Cage Asset (revisi P0 Item 1 & 2, 2026-09-22) — MENGGANTIKAN
 * CageLabelController lama. Perbedaan mendasar: label sekarang untuk ASET
 * FISIK PERMANEN (dicetak SEKALI saat registrasi/generate-massal), bukan
 * per-inbound lagi — jadi TIDAK BISA lagi menampilkan info spesifik isi
 * (customer, produk, berat, lot) seperti label lama, karena satu cage
 * fisik dipakai berkali-kali untuk customer/produk berbeda sepanjang
 * umurnya. Isinya dipangkas jadi murni identitas permanen: barcode, Kode
 * Cage, Jenis Palet, Tare.
 *
 * Barcode Code128 (Item 2, deviasi QR sebelumnya DIBALIK LAGI) — lihat
 * App\Services\BarcodeService::toSvg() (method lama, tidak pernah
 * dihapus, cuma method QR yang berhenti dipakai di jalur cetak label).
 */
class CageAssetLabelController extends Controller
{
    private const MM_TO_POINTS = 2.8346;

    public function show(CageAsset $cageAsset, BarcodeService $barcode): Response
    {
        abort_unless(auth()->user()?->role?->canAccessBackOffice() ?? false, 403);

        $this->registerLabelFont();

        $widthPoints = config('print.label.width_mm') * self::MM_TO_POINTS;
        $heightPoints = config('print.label.height_mm') * self::MM_TO_POINTS;

        $cageAsset->load('palletType');

        $data = [
            'assets' => collect([$cageAsset]),
            'barcodeDataUri' => fn (CageAsset $a) => $barcode->toSvgDataUri($a->barcode),
        ];
        if (request()->boolean('preview')) {
            return response()->view('pdf.label-cage-asset', $data)->header('Cache-Control', 'private, no-store');
        }
        $pdf = Pdf::loadView('pdf.label-cage-asset', $data)->setPaper([0, 0, $widthPoints, $heightPoints]);

        $filename = "label-{$cageAsset->kode}.pdf";

        return request()->boolean('download') ? $pdf->download($filename) : $pdf->stream($filename);
    }

    /**
     * Cetak batch -- kebutuhan eksplisit user untuk hasil "Generate Massal"
     * (banyak aset baru sekaligus, dicetak satu file PDF multi-halaman,
     * satu sticker per halaman, ukuran sama seperti single-label).
     */
    public function batch(): Response
    {
        abort_unless(auth()->user()?->role?->canAccessBackOffice() ?? false, 403);

        $ids = collect(request()->query('ids', []))->map(fn ($id) => (int) $id)->filter();

        abort_if($ids->isEmpty(), 400, 'Tidak ada Cage Asset yang dipilih untuk dicetak.');

        $assets = CageAsset::whereIn('id', $ids)->with('palletType')->orderBy('kode')->get();

        abort_if($assets->isEmpty(), 404);

        $this->registerLabelFont();

        $widthPoints = config('print.label.width_mm') * self::MM_TO_POINTS;
        $heightPoints = config('print.label.height_mm') * self::MM_TO_POINTS;

        $barcode = app(BarcodeService::class);

        $pdf = Pdf::loadView('pdf.label-cage-asset', [
            'assets' => $assets,
            'barcodeDataUri' => fn (CageAsset $a) => $barcode->toSvgDataUri($a->barcode),
        ])->setPaper([0, 0, $widthPoints, $heightPoints]);

        return $pdf->stream('label-cage-asset-batch.pdf');
    }

    private function registerLabelFont(): void
    {
        Pdf::getDomPDF()->getFontMetrics()->registerFont(
            ['family' => 'Anton', 'weight' => 'normal', 'style' => 'normal'],
            resource_path('fonts/Anton-Regular.ttf'),
        );
    }
}
