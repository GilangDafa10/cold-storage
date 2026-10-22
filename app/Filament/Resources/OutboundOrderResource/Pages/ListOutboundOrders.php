<?php

namespace App\Filament\Resources\OutboundOrderResource\Pages;

use App\Filament\Concerns\HasStatusTabs;
use App\Filament\Concerns\OpensRecordDrawers;
use App\Filament\Resources\OutboundOrderResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListOutboundOrders extends ListRecords
{
    use HasStatusTabs;
    use OpensRecordDrawers;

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

    protected function statusTabOptions(): array
    {
        return ['draft' => 'Draft', 'proses' => 'Proses', 'selesai' => 'Selesai'];
    }
}
