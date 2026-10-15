<?php

namespace App\Filament\Resources\OutboundOrderResource\Pages;

use App\Filament\Resources\OutboundOrderResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListOutboundOrders extends ListRecords
{
    protected array $extraBodyAttributes = ['class' => 'wms-outbound-screen'];

    protected static string $resource = OutboundOrderResource::class;

    public function getSubheading(): string
    {
        return 'Kelola permintaan pengiriman, alokasi cage, dan tindak lanjut pengambilan barang.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
