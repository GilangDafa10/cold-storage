<?php

namespace App\Http\Controllers;

use App\Models\Cage;
use App\Models\Setting;
use App\Services\BarcodeService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class InboundCageLabelController extends Controller
{
    public function show(Cage $cage, BarcodeService $barcode): Response
    {
        abort_unless(auth()->user()?->is_active && (auth()->user()?->role?->canAccessBackOffice() ?? false), 403);
        $cage = Cage::withInboundWeight()->with(['cageAsset', 'product', 'customer', 'plannedLocation', 'location'])->findOrFail($cage->id);
        $data = ['cage' => $cage, 'barcodeDataUri' => $barcode->toSvgDataUri($cage->barcode),
            'copies' => Setting::inboundLabelCopies(), 'paper' => config('print.inbound_label'),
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
