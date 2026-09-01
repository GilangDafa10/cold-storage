<?php

namespace App\Filament\Widgets;

use App\CageStatus;
use App\Models\Customer;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/**
 * Dashboard (screen 2, prd.md §5.5): "total berat per customer" — satu
 * baris per Customer yang punya cage aktif (STORED/PARTIAL/PICKED, definisi
 * sama dengan LaporanStockByLocation::reportQuery()), jumlah cage & total
 * berat bersih (kg).
 */
class StockByCustomerWidget extends TableWidget
{
    protected static ?int $sort = -1;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    protected function activeStatuses(): array
    {
        return [CageStatus::STORED, CageStatus::PARTIAL, CageStatus::PICKED];
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Total Berat per Pelanggan')
            ->query(
                Customer::query()->whereHas('cages', fn ($query) => $query->whereIn('status', $this->activeStatuses()))
            )
            ->columns([
                Tables\Columns\TextColumn::make('nama')->label('Pelanggan'),
                Tables\Columns\TextColumn::make('jml_cage')
                    ->label('Jml Cage')
                    ->state(fn (Customer $record) => $record->cages()->whereIn('status', $this->activeStatuses())->count()),
                Tables\Columns\TextColumn::make('total_berat')
                    ->label('Total Berat Bersih (kg)')
                    ->state(fn (Customer $record) => number_format(
                        (float) $record->cages()->whereIn('status', $this->activeStatuses())->sum('net_kg'),
                        2
                    )),
            ])
            ->paginated(false);
    }
}
