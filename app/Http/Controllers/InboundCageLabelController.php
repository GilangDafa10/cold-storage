<?php

namespace App\Http\Controllers;

use App\Models\Cage;
use App\Services\BarcodeService;
use App\Services\CageCodeGenerator;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class InboundCageLabelController extends Controller
{
    public function show(Cage $cage, BarcodeService $barcode): Response
    {
        abort_unless(auth()->user()?->is_active && (auth()->user()?->role?->canAccessBackOffice() ?? false), 403);
        $cage = Cage::withInboundWeight()->with(['cageAsset', 'product', 'customer', 'plannedLocation', 'location'])->findOrFail($cage->id);
        if (request()->has('revision')) {
            $revision = request()->query('revision');
            abort_unless(is_string($revision) && $revision === (string) $cage->label_revision, 409, 'Label sudah diperbarui. Cetak ulang label terbaru.');
        }
        $data = ['cage' => $cage, 'barcodeDataUri' => $barcode->toSvgDataUri($cage->labelBarcode()),
            'copies' => $cage->cageAsset->inboundLabelCopies(), 'paper' => config('print.inbound_label'),
            'labelCode' => app(CageCodeGenerator::class)->forLabel($cage),
            'destination' => $cage->location?->kode ?? $cage->planned_location_code ?? $cage->plannedLocation?->kode ?? 'Belum ditentukan'];
        if (request()->boolean('download')) {
            return Pdf::loadView('inbound.cage-label', $data)
                ->setOption('defaultMediaType', 'print')
                ->setPaper([0, 0, $data['paper']['width_mm'] * 72 / 25.4, $data['paper']['height_mm'] * 72 / 25.4])
                ->download('label-inbound-'.$cage->cage_id.'.pdf');
        }

        return response()->view('inbound.cage-label', $data)->header('Cache-Control', 'private, no-store');
    }
}
