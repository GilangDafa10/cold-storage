<?php

namespace App\Filament\Resources\InboundOrderResource\Pages;

use App\Filament\Concerns\HasStatusTabs;
use App\Filament\Resources\InboundOrderResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListInboundOrders extends ListRecords
{
    use HasStatusTabs;

    protected array $extraBodyAttributes = ['class' => 'wms-inbound-screen'];

    protected static string $resource = InboundOrderResource::class;

    protected static string $view = 'filament.resources.inbound-order-resource.pages.list-inbound-orders';

    public function getSubheading(): string
    {
        return 'Kelola penerimaan barang, penimbangan, dan persiapan cage sebelum disimpan.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }

    protected function statusTabOptions(): array
    {
        return ['draft' => 'Perlu ditimbang', 'proses' => 'Putaway', 'selesai' => 'Selesai'];
    }

    public function resetInboundFilters(): void
    {
        $this->activeTab = 'all';
        $this->removeTableFilters();
    }
}
