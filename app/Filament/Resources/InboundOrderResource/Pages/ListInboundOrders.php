<?php

namespace App\Filament\Resources\InboundOrderResource\Pages;

use App\Filament\Resources\InboundOrderResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListInboundOrders extends ListRecords
{
    protected array $extraBodyAttributes = ['class' => 'wms-inbound-screen'];

    protected static string $resource = InboundOrderResource::class;

    protected static string $view = 'filament.resources.inbound-order-resource.pages.list-inbound-orders';

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
