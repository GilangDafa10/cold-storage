<?php

namespace App\Filament\Concerns;

use Filament\Resources\Components\Tab;
use Illuminate\Database\Eloquent\Builder;

/** Read-only views of the resource's existing status values and authorized query. */
trait HasStatusTabs
{
    abstract protected function statusTabOptions(): array;

    public function getTabs(): array
    {
        $counts = static::getResource()::getEloquentQuery()
            ->selectRaw('status, COUNT(*) AS aggregate')->groupBy('status')->pluck('aggregate', 'status');

        $tabs = ['all' => Tab::make('Semua')->badge($counts->sum())];
        foreach ($this->statusTabOptions() as $status => $label) {
            $tabs[$status] = Tab::make($label)
                ->badge($counts[$status] ?? 0)
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', $status));
        }

        return $tabs;
    }
}
