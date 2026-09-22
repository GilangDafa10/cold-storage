<?php

namespace App\Filament\Resources\CageAssetResource\Pages;

use App\Filament\Resources\CageAssetResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditCageAsset extends EditRecord
{
    protected static string $resource = CageAssetResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
