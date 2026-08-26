<?php

namespace App\Filament\Resources\OutboundOrderResource\Pages;

use App\Filament\Resources\OutboundOrderResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditOutboundOrder extends EditRecord
{
    protected static string $resource = OutboundOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
