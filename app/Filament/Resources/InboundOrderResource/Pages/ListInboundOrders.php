<?php

namespace App\Filament\Resources\InboundOrderResource\Pages;

use App\Filament\Concerns\HasStatusTabs;
use App\Filament\Concerns\OpensRecordDrawers;
use App\Filament\Pages\InboundWork;
use App\Filament\Resources\InboundOrderResource;
use Filament\Actions;
use Filament\Forms\Form;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;

class ListInboundOrders extends ListRecords
{
    use HasStatusTabs;
    use OpensRecordDrawers {
        getFooter as private getRecordDrawerFooter;
        rendering as private renderBookmarkedRecord;
    }

    protected array $extraBodyAttributes = ['class' => 'wms-inbound-screen'];

    protected static string $resource = InboundOrderResource::class;

    protected static string $view = 'filament.resources.inbound-order-resource.pages.list-inbound-orders';

    public function mount(): void
    {
        parent::mount();
        if ($this->defaultAction === 'create') {
            $this->defaultAction = null;
            $this->redirect(InboundWork::getUrl(), navigate: true);
        }
    }

    public function rendering(): void
    {
        $this->renderBookmarkedRecord();
    }

    public function getFooter(): ?View
    {
        return $this->getRecordDrawerFooter();
    }

    public function getSubheading(): string
    {
        return 'Kelola penerimaan barang, penimbangan, dan persiapan cage sebelum disimpan.';
    }

    protected function getHeaderActions(): array
    {
        return [Actions\Action::make('create')->label('Input Inbound')->icon('heroicon-o-plus')
            ->url(InboundWork::getUrl())->authorize(fn () => InboundOrderResource::canCreate())];
    }

    protected function configureEditAction(Tables\Actions\EditAction $action): void
    {
        parent::configureEditAction($action);

        $action->url(null)
            ->form(fn (Form $form): Form => InboundOrderResource::form($form, compact: true, drawer: true));
    }

    #[On('inbound-cages-updated')]
    public function refreshInboundCages(): void
    {
        $this->flushCachedTableRecords();
        $this->getMountedTableAction()?->getRecord()?->refresh();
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
