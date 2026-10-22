<?php

namespace App\Support;

use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\CageLocationMovement;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\OrderDateCorrection;
use App\Models\OutboundOrder;
use App\Models\Pick;
use App\Models\PickIssue;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Collection;

class ActivityLogDisplay
{
    /** Resolve identities for one table page, without querying arbitrary log table names. */
    public static function labels(Collection $logs): array
    {
        $models = [
            'cages' => [Cage::class, ['cageAsset']],
            'inbound_orders' => [InboundOrder::class, []],
            'outbound_orders' => [OutboundOrder::class, []],
            'invoices' => [Invoice::class, []],
            'picks' => [Pick::class, ['cage.cageAsset', 'outboundOrder']],
            'stock_movements' => [StockMovement::class, ['cage.cageAsset']],
            'locations' => [Location::class, []],
            'cage_assets' => [CageAsset::class, []],
            'products' => [Product::class, []],
            'cage_location_movements' => [CageLocationMovement::class, ['cage.cageAsset']],
            'pick_issues' => [PickIssue::class, []],
            'order_date_corrections' => [OrderDateCorrection::class, []],
            'users' => [User::class, []],
        ];
        $labels = [];
        foreach ($logs->groupBy('tabel') as $table => $entries) {
            $sources = collect();
            if (isset($models[$table])) {
                [$model, $relations] = $models[$table];
                $sources = $model::query()->with($relations)->whereKey($entries->pluck('record_id'))->get()->keyBy('id');
            }
            foreach ($entries as $log) {
                $record = $sources->get($log->record_id);
                $identity = $record ? match ($table) {
                    'cages' => $record->cage_id,
                    'picks' => implode(' · ', array_filter([$record->cage?->cage_id, $record->outboundOrder?->no])),
                    'stock_movements', 'cage_location_movements' => $record->cage?->cage_id,
                    'locations', 'cage_assets', 'products' => $record->kode,
                    'pick_issues' => $record->cage_code ?: $record->order_no,
                    'order_date_corrections' => $record->order_no,
                    'users' => $record->name.' (@'.$record->username.')',
                    default => $record->no,
                } : null;
                $labels[$log->id] = $identity ?: 'Catatan #'.$log->record_id.' · '.str_replace('_', ' ', $table);
            }
        }

        return $labels;
    }
}
