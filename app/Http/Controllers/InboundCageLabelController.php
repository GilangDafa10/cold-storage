<?php

namespace App\Http\Controllers;

use App\Models\Cage;
use App\Services\BarcodeService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class InboundCageLabelController extends Controller
{
    public function show(Cage $cage, BarcodeService $barcode): Response
    {
        abort_unless(auth()->user()?->is_active && (auth()->user()?->role?->canAccessBackOffice() ?? false), 403);
        $cage = Cage::withInboundWeight()->with(['cageAsset', 'product', 'customer', 'plannedLocation', 'location'])->findOrFail($cage->id);
        $data = ['cage' => $cage, 'barcodeDataUri' => $barcode->toSvgDataUri($cage->barcode)];
        if (request()->boolean('download')) {
            return Pdf::loadView('inbound.cage-label', $data)
                ->setPaper([0, 0, config('print.label.width_mm') * 2.8346, config('print.label.height_mm') * 2.8346])
                ->download('label-inbound-'.$cage->cage_id.'.pdf');
        }

        return response()->view('inbound.cage-label', $data)->header('Cache-Control', 'private, no-store');
    }
}
