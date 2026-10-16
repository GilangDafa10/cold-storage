<?php

namespace App\Filament\Resources\OutboundOrderResource\Pages;

use App\Filament\Concerns\HasStatusTabs;
use App\Filament\Resources\OutboundOrderResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListOutboundOrders extends ListRecords
{
    use HasStatusTabs;

    protected static string $resource = OutboundOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }

    protected function statusTabOptions(): array
    {
        return ['draft' => 'Draft', 'proses' => 'Proses', 'selesai' => 'Selesai'];
    }
}
