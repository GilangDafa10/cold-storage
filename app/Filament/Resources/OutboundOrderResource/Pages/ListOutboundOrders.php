<?php

namespace App\Filament\Resources\OutboundOrderResource\Pages;

use App\Filament\Concerns\HasStatusTabs;
use App\Filament\Concerns\OpensRecordDrawers;
use App\Filament\Pages\OutboundWork;
use App\Filament\Resources\OutboundOrderResource;
use App\Filament\Support\DrawerEdit;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables;

class ListOutboundOrders extends ListRecords
{
    use HasStatusTabs;
    use OpensRecordDrawers;

    protected array $extraBodyAttributes = ['class' => 'wms-outbound-screen wms-inbound-screen'];

    protected static string $resource = OutboundOrderResource::class;

    protected static string $view = 'filament.resources.outbound-order-resource.pages.list-outbound-orders';

    public function getSubheading(): string
    {
        return 'Kelola permintaan pengiriman, alokasi cage, dan tindak lanjut pengambilan barang.';
    }

    public function mount(): void
    {
        parent::mount();
        if ($this->defaultAction === 'create') {
            $this->defaultAction = null;
            $this->redirect(OutboundWork::getUrl(), navigate: true);
        }
    }

    protected function getHeaderActions(): array
    {
        return [Actions\Action::make('create')->label('Input Outbound')->icon('heroicon-o-plus')
            ->url(OutboundWork::getUrl())->authorize(fn () => OutboundOrderResource::canCreate())];
    }

    protected function configureEditAction(Tables\Actions\EditAction $action): void
    {
        parent::configureEditAction($action);
        DrawerEdit::configure($action, OutboundOrderResource::class);
    }

    public function resetOutboundFilters(): void
    {
        $this->activeTab = 'all';
        $this->tableSearch = '';
        $this->removeTableFilters();
    }

    protected function statusTabOptions(): array
    {
        return ['draft' => 'Draft', 'proses' => 'Proses', 'selesai' => 'Selesai'];
    }
}
