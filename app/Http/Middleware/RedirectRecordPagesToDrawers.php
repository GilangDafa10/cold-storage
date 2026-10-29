<?php

namespace App\Http\Middleware;

use App\Filament\Resources\CageResource;
use App\Filament\Resources\InboundOrderResource;
use Closure;
use Filament\Resources\Pages\EditRecord;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Old bookmarks and global-search URLs open the corresponding list drawer. */
class RedirectRecordPagesToDrawers
{
    public function handle(Request $request, Closure $next): Response
    {
        $page = explode('@', (string) $request->route()?->getAction('controller'))[0];
        if ($request->isMethod('GET') && (is_subclass_of($page, EditRecord::class) || is_subclass_of($page, ViewRecord::class))) {
            $resource = $page::getResource();
            $record = $resource::resolveRecordRouteBinding($request->route('record'));
            abort_unless($record, 404);
            $editing = is_subclass_of($page, EditRecord::class);
            abort_unless($editing ? $resource::canEdit($record) : $resource::canView($record), 403);

            // Explicit cage links may request a page; editing bookmarks still
            // return to the list, where invoice edits now open a centered modal.
            if ($resource === CageResource::class && ! $editing && $request->boolean('fullPage')) {
                return $next($request);
            }

            if ($resource === CageResource::class) {
                return redirect(CageResource::getUrl('index', ['activeTab' => 'all', 'tableAction' => 'view', 'tableActionRecord' => $record->getRouteKey()]));
            }

            return redirect($resource::getUrl('index', [
                'tableAction' => $editing ? 'edit' : ($resource === InboundOrderResource::class ? 'detailInbound' : 'view'),
                'tableActionRecord' => $record->getRouteKey(),
            ]));
        }

        return $next($request);
    }
}
