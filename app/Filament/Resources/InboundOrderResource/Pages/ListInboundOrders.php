<?php

namespace App\Filament\Resources\InboundOrderResource\Pages;

use App\Filament\Concerns\HasStatusTabs;
use App\Filament\Concerns\OpensRecordDrawers;
use App\Filament\Resources\InboundOrderResource;
use App\Models\InboundOrder;
use App\Services\ActivityLogger;
use Filament\Actions;
use Filament\Forms\Form;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\MaxWidth;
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

    protected bool $openInboundFromHome = false;

    public function rendering(): void
    {
        $this->renderBookmarkedRecord();

        if ($this->defaultAction === 'create' && empty($this->mountedActions)) {
            // Render the form with the page so an early SPA update cannot replace
            // the table while its Alpine component is still loading.
            $this->defaultAction = null;
            $this->mountAction('create');
            $this->openInboundFromHome = $this->getMountedAction()?->getName() === 'create';
        }
    }

    public function getFooter(): ?View
    {
        // URL actions can mount before the SPA modal's Alpine component is ready.
        if ($this->openInboundFromHome) {
            return view('filament.partials.bookmarked-drawer', ['modalId' => $this->getId().'-action']);
        }

        return $this->getRecordDrawerFooter();
    }

    public function getSubheading(): string
    {
        return 'Kelola penerimaan barang, penimbangan, dan persiapan cage sebelum disimpan.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('Inbound Order')
                ->icon('heroicon-o-plus')
                ->modalHeading('Inbound Order baru')
                ->modalDescription('Catat penerimaan barang tanpa meninggalkan daftar.')
                ->modalWidth(MaxWidth::TwoExtraLarge)
                ->stickyModalHeader()
                ->stickyModalFooter()
                ->extraModalWindowAttributes(['class' => 'kent-inbound-create-modal'])
                ->modalSubmitActionLabel('Simpan inbound')
                ->modalFooterActionsAlignment(Alignment::End)
                ->modalFooterActions(fn (Actions\CreateAction $action): array => [
                    $action->getModalCancelAction(),
                    $action->getModalSubmitAction(),
                ])
                ->createAnother(false)
                ->databaseTransaction()
                ->successNotificationTitle('Inbound order berhasil dibuat')
                ->after(function (InboundOrder $record): void {
                    ActivityLogger::record('inbound.buat_order', 'inbound_orders', $record->id);
                }),
        ];
    }

    protected function configureCreateAction(Actions\CreateAction|Tables\Actions\CreateAction $action): void
    {
        parent::configureCreateAction($action);

        // Keep the resource's authorization, while opening the form on this list.
        $action->url(null)
            ->form(fn (Form $form): Form => InboundOrderResource::form($form, compact: true));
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
