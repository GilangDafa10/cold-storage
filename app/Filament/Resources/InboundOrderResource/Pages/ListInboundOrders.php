<?php

namespace App\Filament\Resources\InboundOrderResource\Pages;

use App\Filament\Resources\InboundOrderResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListInboundOrders extends ListRecords
{
    protected static string $resource = InboundOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
