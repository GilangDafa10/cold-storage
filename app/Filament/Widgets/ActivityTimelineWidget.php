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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ActivityTimelineWidget extends Widget
{
    protected static string $view = 'filament.widgets.activity-timeline-widget';

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return LogAktivitas::canAccess();
    }

    protected function getViewData(): array
    {
        abort_unless(static::canView(), 403);
        $today = now('Asia/Jakarta')->startOfDay();
        $logs = ActivityLog::visibleTo(auth()->user())->where('aksi', 'not like', 'demo.showcase.%')
            ->with('user')->orderByDesc('waktu')->orderByDesc('id')->limit(5)->get();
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
                'user' => $log->actorLabel(),
                'time' => $log->waktu->timezone('Asia/Jakarta'),
            ]),
            'movementDate' => $today->translatedFormat('d M Y'),
            'movements' => $this->dailyMovements($today),
        ];
    }

    protected function dailyMovements(Carbon $today): array
    {
        // Aggregate in SQL, preserving receipt weight and confirmed-exit definitions.
        $incoming = Cage::query()->where('tgl_masuk', '>=', $today->toDateString())
            ->where('tgl_masuk', '<', $today->copy()->addDay()->toDateString())
            ->select(['cages.id as cage_id', 'inbound_id as order_id', 'customer_id'])
            ->withInboundWeight();
        $outgoing = Pick::exited()->where('gateout_at', '>=', $today)
            ->where('gateout_at', '<', $today->copy()->addDay())
            ->leftJoin('outbound_orders', 'outbound_orders.id', '=', 'picks.outbound_id')
            ->select(['picks.cage_id', 'picks.outbound_id as order_id', 'outbound_orders.customer_id', 'picks.net_kg_keluar']);

        $result = [];
        foreach (['in' => [$incoming, 'inbound_net_kg'], 'out' => [$outgoing, 'net_kg_keluar']] as $direction => [$source, $weight]) {
            $rows = DB::query()->fromSub($source, 'movements');
            $totalsQuery = (clone $rows)->selectRaw("1 as is_total, NULL as customer_id, NULL as nama, COUNT(DISTINCT cage_id) as cages, COUNT(DISTINCT order_id) as orders, COALESCE(SUM({$weight}), 0) as kg");
            $customersQuery = $rows->leftJoin('customers', 'customers.id', '=', 'movements.customer_id')
                ->selectRaw("0 as is_total, movements.customer_id, customers.nama, COUNT(DISTINCT movements.cage_id) as cages, 0 as orders, COALESCE(SUM({$weight}), 0) as kg")
                ->groupBy('movements.customer_id', 'customers.nama');
            // One statement keeps totals and customer rows on the same database snapshot.
            $summary = $totalsQuery->unionAll($customersQuery)->get();
            $totals = $summary->firstWhere('is_total', 1);
            $customers = $summary->where('is_total', 0)->sortBy([['kg', 'desc'], ['customer_id', 'asc']])->values();

            $result[$direction] = [
                'cages' => (int) $totals->cages,
                'orders' => (int) $totals->orders,
                'kg' => round((float) $totals->kg, 2),
                'customers' => $customers->map(fn ($customer) => [
                    'name' => $customer->nama ?? 'Pelanggan tidak tersedia',
                    'cages' => (int) $customer->cages,
                    'kg' => round((float) $customer->kg, 2),
                ])->all(),
            ];
        }

        return $result;
    }
}
