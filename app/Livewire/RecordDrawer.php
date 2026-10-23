<?php

namespace App\Livewire;

use App\Filament\Resources\CageResource;
use App\Filament\Support\DrawerEdit;
use App\Filament\Support\RecordDrawerContent;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Actions\EditAction;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Infolists\Concerns\InteractsWithInfolists;
use Filament\Infolists\Contracts\HasInfolists;
use Filament\Infolists\Infolist;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class RecordDrawer extends Component implements HasActions, HasForms, HasInfolists
{
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithInfolists;

    #[Locked]
    public string $kind = 'cage';

    #[Locked]
    public ?int $recordId = null;

    #[On('open-record-drawer')]
    public function open(string $kind, int $id): void
    {
        $resource = RecordDrawerContent::resource($kind);
        $record = $resource::getEloquentQuery()->findOrFail($id);
        RecordDrawerContent::authorize($kind, $record);
        $this->resetMountedActionProperties();
        $this->kind = $kind;
        $this->recordId = $id;
        $this->mountAction('details');
    }

    public function drawerRecord(): ?Model
    {
        if (! $this->recordId) {
            return null;
        }
        $record = RecordDrawerContent::resource($this->kind)::getEloquentQuery()->findOrFail($this->recordId);
        RecordDrawerContent::authorize($this->kind, $record);

        return $record;
    }

    public function detailsAction(): Action
    {
        return Action::make('details')->record(fn () => $this->drawerRecord())
            ->slideOver()->modalWidth('2xl')->stickyModalHeader()->stickyModalFooter()
            ->extraModalWindowAttributes(fn () => ['class' => 'wms-record-detail-drawer'.($this->kind === 'invoice' ? ' kent-invoice-detail-drawer' : '')])
            ->modalHeading(fn (?Model $record): string => (string) ($record?->no ?? $record?->cage_id ?? 'Detail'))
            ->modalSubmitAction(false)->modalCancelAction(fn ($action) => in_array($this->kind, ['cage', 'invoice']) ? false : $action->label('Tutup')->color('primary'))
            ->infolist(fn (Infolist $infolist, Model $record): Infolist => RecordDrawerContent::infolist($infolist, $record))
            ->extraModalFooterActions(function (): array {
                $resource = RecordDrawerContent::resource($this->kind);
                $record = $this->drawerRecord();
                if ($record && $this->kind === 'cage') {
                    return $resource::canView($record) ? CageResource::drawerActions($record) : [];
                }
                if ($record instanceof \App\Models\Invoice) {
                    $actions = [
                        Action::make('invoiceDocument')->label('Lihat Invoice')->color('warning')->icon('heroicon-o-document-text')
                            ->url(route('invoices.print', $record))->openUrlInNewTab()
                            ->requiresConfirmation(fn () => \App\Filament\Support\CompanyIdentityWarning::isIncomplete())
                            ->modalHeading(fn () => \App\Filament\Support\CompanyIdentityWarning::isIncomplete() ? \App\Filament\Support\CompanyIdentityWarning::modalHeading() : null)
                            ->modalDescription(fn () => \App\Filament\Support\CompanyIdentityWarning::isIncomplete() ? \App\Filament\Support\CompanyIdentityWarning::modalDescription() : null)
                            ->modalSubmitActionLabel('Tetap Cetak'),
                        Action::make('invoiceCharges')->label('Tagihan')->color('info')->icon('heroicon-o-list-bullet')
                            ->alpineClickHandler('$dispatch("invoice-section", { id: '.(int) $record->id.' })'),
                    ];
                    if ($resource::canEdit($record)) {
                        $actions[] = DrawerEdit::configure(EditAction::make('edit')->record($record), $resource);
                    }
                    $actions[] = \Filament\Actions\DeleteAction::make('deleteInvoice')->record($record)
                        ->label('Hapus invoice')->icon('heroicon-o-trash')->hiddenLabel()->button()->color('danger')
                        ->extraAttributes(['class' => 'kent-invoice-delete', 'aria-label' => 'Hapus invoice', 'title' => ''])
                        ->authorize(fn () => $resource::canDelete($record))
                        ->before(fn () => \Illuminate\Support\Facades\Gate::authorize('delete', $record))
                        ->modalHeading('Hapus invoice?')->cancelParentActions();
                    return $actions;
                }
                if (! $record || ! $resource::canEdit($record)) {
                    return [];
                }

                return [DrawerEdit::configure(EditAction::make('edit')->record($record), $resource)];
            });
    }

    #[On('invoice-lines-updated')]
    public function refreshInvoiceSummary(int $invoiceId): void
    {
        // drawerRecord() re-reads totals after the relation manager recalculates.
    }

    public function render()
    {
        return view('livewire.record-drawer');
    }
}
