<?php

namespace App\Filament\Support;

use App\Filament\Resources\InboundOrderResource;
use App\Filament\Resources\InvoiceResource;
use App\Filament\Resources\OutboundOrderResource;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\OutboundOrder;
use App\Services\ActivityLogger;
use App\Services\OutboundOrderEditService;
use App\Services\StockReservationService;
use Filament\Actions\EditAction;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Tables\Actions\EditAction as TableEditAction;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** Keep resource validation and business guards when editing inside a drawer. */
class DrawerEdit
{
    public static function configure(EditAction|TableEditAction $action, string $resource): EditAction|TableEditAction
    {
        if ($resource === InvoiceResource::class) {
            $action->modalHeading('Ubah Invoice')->modalDescription(fn (Model $record) => $record->no);
        }

        return $action->url(null)->label('Ubah')->color('primary')
            ->authorize(fn (Model $record): bool => $resource::canEdit($record))
            ->slideOver()->modalWidth('2xl')->stickyModalHeader()->stickyModalFooter()
            ->extraModalWindowAttributes(['class' => 'wms-record-detail-drawer'.($resource === InvoiceResource::class ? ' kent-invoice-detail-drawer kent-invoice-edit-drawer' : '').($resource::getNavigationGroup() === 'Master Data' ? ' kent-master-form' : '')], merge: true)
            ->modalSubmitActionLabel('Simpan perubahan')
            ->form(fn (Form $form): Form => match ($resource) {
                InboundOrderResource::class => $resource::form($form, compact: true, drawer: true),
                OutboundOrderResource::class => $resource::form($form, drawer: true),
                InvoiceResource::class => $resource::form($form, compact: true),
                default => $resource::getNavigationGroup() === 'Master Data'
                    ? MasterDataForm::configure($resource::form($form))
                    : $resource::form($form),
            })
            ->databaseTransaction()
            ->beforeFormValidated(function ($livewire) use ($action, $resource): void {
                if ($resource === OutboundOrderResource::class) {
                    $form = $livewire instanceof HasTable && $livewire->getMountedTableAction()
                        ? $livewire->getMountedTableActionForm() : $livewire->getMountedActionForm();
                    // Filament reloads relationship state after validation. Preserve the
                    // submitted repeater before that reload, and let the service validate it.
                    $action->mergeArguments(['drawerInput' => (array) $form->getRawState()]);
                }
            })
            ->using(function (Model $record, array $data, array $arguments, $livewire) use ($resource): Model {
                $form = $livewire instanceof HasTable && $livewire->getMountedTableAction()
                    ? $livewire->getMountedTableActionForm()
                    : $livewire->getMountedActionForm();
                // The resource policy is checked again at submission, not only at mount.
                abort_unless($resource::canEdit($record), 403);
                if ($record instanceof InboundOrder) {
                    try {
                        return app(StockReservationService::class)->run($record->customer_id, function () use ($record, $data) {
                            $record = InboundOrder::lockForUpdate()->findOrFail($record->id);
                            $record->update($data);

                            return $record;
                        });
                    } catch (ValidationException $error) {
                        throw ValidationException::withMessages(collect($error->errors())->mapWithKeys(
                            fn ($messages, $key) => [$form->getStatePath().'.'.$key => $messages]
                        )->all());
                    }
                }
                if ($record instanceof OutboundOrder) {
                    try {
                        $result = app(OutboundOrderEditService::class)->save($record, $arguments['drawerInput'] ?? $data);
                    } catch (\RuntimeException $error) {
                        if ($error->getMessage() !== 'stock-busy') {
                            throw $error;
                        }
                        throw ValidationException::withMessages([$form->getStatePath().'.lines' => 'Data stok sedang diproses. Coba simpan kembali.']);
                    } catch (ValidationException $error) {
                        if (isset($error->errors()['data.edit_revision'])) {
                            Notification::make()->danger()->title('Order diperbarui operator lain')
                                ->body($error->errors()['data.edit_revision'][0])->persistent()->send();
                        }
                        throw ValidationException::withMessages(collect($error->errors())->mapWithKeys(
                            fn ($messages, $key) => [preg_replace('/^data\./', $form->getStatePath().'.', $key) => $messages]
                        )->all());
                    }
                    if ($result['regenerate']) {
                        Notification::make()->warning()->title('Generate Pick List kembali')
                            ->body('Customer atau baris SKU berubah. Pick list pending lama telah dibatalkan; stok fisik tidak berubah.')->persistent()->send();
                    }

                    return $result['order'];
                }

                if ($record instanceof Invoice) {
                    $record->refresh();
                    $before = $record->status;
                    if (isset($data['status']) && ! $record->canTransitionTo($data['status'], auth()->user())) {
                        throw ValidationException::withMessages([$form->getStatePath().'.status' => 'Perubahan status ini tidak diizinkan. Penerbitan dan pembukaan kembali invoice hanya oleh Supervisor.']);
                    }
                    if (! $record->isDraft()) {
                        unset($data['diskon'], $data['ppn_auto'], $data['ppn']);
                    }
                    $record->update($data);
                    if ($before !== $record->status) {
                        ActivityLogger::record('invoicing.ubah_status', 'invoices', $record->id);
                        $livewire->dispatch('invoice-status-updated', invoiceId: $record->getKey());
                    }
                } else {
                    $record->update($data);
                }

                return $record;
            });
    }
}
