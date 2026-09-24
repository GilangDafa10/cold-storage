<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Services\BarcodeService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/**
 * Cetak Label Barcode Lokasi Rak (revisi P3-8, spek 11) -- dicetak SEKALI
 * di awal, ditempel di rak. Isi barcode = kode lokasi persis (Code128),
 * sama dengan yang dicari Scan Putaway (`Location::where('kode', ...)`).
 * Pola sama dengan CageAssetLabelController; ukuran dari
 * config('print.label_location') (terpisah dari stiker cage).
 */
class LocationLabelController extends Controller
{
    private const MM_TO_POINTS = 2.8346;

    public function show(Location $location, BarcodeService $barcode): Response
    {
        abort_unless(auth()->user()?->role?->canAccessBackOffice() ?? false, 403);

        return $this->render(collect([$location]), $barcode, "label-lokasi-{$location->kode}.pdf");
    }

    public function batch(BarcodeService $barcode): Response
    {
        abort_unless(auth()->user()?->role?->canAccessBackOffice() ?? false, 403);

        $ids = collect(request()->query('ids', []))->map(fn ($id) => (int) $id)->filter();

        abort_if($ids->isEmpty(), 400, 'Tidak ada lokasi yang dipilih untuk dicetak.');
        abort_if($ids->count() > config('print.label_location.max_batch'), 400, 'Maksimal '.config('print.label_location.max_batch').' label per cetak.');

        $locations = Location::whereIn('id', $ids)->naturalOrder()->get();

        abort_if($locations->isEmpty(), 404);

        return $this->render($locations, $barcode, 'label-lokasi-batch.pdf');
    }

    private function render($locations, BarcodeService $barcode, string $filename): Response
    {
        Pdf::getDomPDF()->getFontMetrics()->registerFont(
            ['family' => 'Anton', 'weight' => 'normal', 'style' => 'normal'],
            resource_path('fonts/Anton-Regular.ttf'),
        );

        $pdf = Pdf::loadView('pdf.label-lokasi', [
            'locations' => $locations,
            'barcodeDataUri' => fn (Location $l) => $barcode->toSvgDataUri($l->kode),
        ])->setPaper([
            0, 0,
            config('print.label_location.width_mm') * self::MM_TO_POINTS,
            config('print.label_location.height_mm') * self::MM_TO_POINTS,
        ]);

        return $pdf->stream($filename);
    }
}
