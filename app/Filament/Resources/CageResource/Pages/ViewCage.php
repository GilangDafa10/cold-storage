<?php

namespace App\Filament\Resources\CageResource\Pages;

use App\Filament\Resources\CageResource;
use App\Models\Cage;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewCage extends ViewRecord
{
    protected static string $resource = CageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('cetakLabel')
                ->label('Cetak Label')
                ->icon('heroicon-o-printer')
                ->url(fn (Cage $record) => route('cages.label', $record))
                ->openUrlInNewTab(),
        ];
    }
}
