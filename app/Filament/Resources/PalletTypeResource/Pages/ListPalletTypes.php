<?php

namespace App\Filament\Resources\PalletTypeResource\Pages;

use App\Filament\Resources\PalletTypeResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListPalletTypes extends ListRecords
{
    protected static string $resource = PalletTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
