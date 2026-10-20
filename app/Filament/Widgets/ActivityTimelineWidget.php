<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\LogAktivitas;
use App\Models\ActivityLog;
use App\Models\Cage;
use App\Models\CageLocationMovement;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\OutboundOrder;
use App\Models\Pick;
use App\Models\PickIssue;
use App\Models\StockMovement;
use App\Services\ActivityLogger;
use Filament\Widgets\Widget;

class ActivityTimelineWidget extends Widget
{
    protected static string $view = 'filament.widgets.activity-timeline-widget';

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = ['default' => 1, 'md' => 2, 'xl' => 1];

    public static function canView(): bool
    {
        return LogAktivitas::canAccess();
    }

    protected function getViewData(): array
    {
        $logs = ActivityLog::query()->where('aksi', 'not like', 'demo.showcase.%')->with('user')->orderByDesc('waktu')->orderByDesc('id')->limit(4)->get();
        $sources = [];
        // Resolve only known source types, in batches, without querying arbitrary table names.
        $models = [
            'cages' => [Cage::class, ['cageAsset']],
            'inbound_orders' => [InboundOrder::class, []],
            'outbound_orders' => [OutboundOrder::class, []],
            'invoices' => [Invoice::class, []],
            'picks' => [Pick::class, ['cage.cageAsset']],
            'stock_movements' => [StockMovement::class, ['cage.cageAsset']],
            'locations' => [Location::class, []],
            'cage_location_movements' => [CageLocationMovement::class, ['cage.cageAsset']],
            'pick_issues' => [PickIssue::class, []],
        ];

        foreach ($logs->groupBy('tabel') as $table => $entries) {
            if (! isset($models[$table])) {
                continue;
            }
            [$model, $relations] = $models[$table];
            $sources[$table] = $model::query()->with($relations)->whereKey($entries->pluck('record_id'))->get()
                ->mapWithKeys(fn ($record) => [$record->id => match ($table) {
                    'cages' => $record->cage_id,
                    'picks', 'stock_movements', 'cage_location_movements' => $record->cage?->cage_id,
                    'locations' => $record->kode,
                    'pick_issues' => $record->cage_code ?? $record->order_no,
                    default => $record->no,
                }])->all();
        }

        return [
            'activities' => $logs->map(fn (ActivityLog $log) => [
                'id' => $log->id,
                'label' => ActivityLogger::label($log->aksi),
                'subject' => $sources[$log->tabel][$log->record_id] ?? 'Catatan #'.$log->record_id,
                'user' => $log->user?->name ?? '—',
                'time' => $log->waktu,
            ]),
        ];
    }
}
