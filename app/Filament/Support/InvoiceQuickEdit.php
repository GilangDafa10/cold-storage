<?php

namespace App\Filament\Support;

use App\Filament\Resources\InvoiceResource;
use App\Models\Invoice;
use App\Services\ActivityLogger;
use App\Services\MonthlyInvoiceService;
use App\Services\StockReservationService;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Tables\Actions\EditAction as TableEditAction;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Validation\ValidationException;

/** A staged edit: changing fields or cancelling never saves invoice values. */
class InvoiceQuickEdit
{
    public static function configure(EditAction|TableEditAction $action): EditAction|TableEditAction
    {
        return $action->url(null)->label('Ubah')->icon('heroicon-o-pencil-square')->color('primary')
            ->authorize(fn (Invoice $record) => InvoiceResource::canEdit($record))
            ->modalHeading('Ubah invoice')
            ->modalDescription(fn (Invoice $record) => $record->no.' · '.$record->customer->nama)
            ->slideOver(false)->modalWidth('xl')->stickyModalHeader()->stickyModalFooter()
            ->extraModalWindowAttributes(['class' => 'kent-invoice-quick-edit'], merge: true)
            ->modalSubmitActionLabel('Simpan')->modalCancelActionLabel('Batal')
            ->extraModalFooterActions(function (Invoice $record) use ($action): array {
                $delete = $action instanceof TableEditAction
                    ? GuardedDelete::action()->name('deleteInvoice')
                    : DeleteAction::make('deleteInvoice');

                return [$delete->record($record)->label('Hapus invoice')->icon('heroicon-o-trash')->iconButton()
                    ->tooltip('Hapus invoice')->authorize(fn () => InvoiceResource::canDelete($record))
                    ->before(fn () => abort_unless(InvoiceResource::canDelete($record->fresh()), 403))
                    ->modalHeading('Hapus invoice?')
                    ->action(function (Invoice $record, $action): void {
                        app(StockReservationService::class)->run($record->customer_id, function () use ($record): void {
                            $invoice = Invoice::query()->lockForUpdate()->findOrFail($record->id);
                            abort_unless(InvoiceResource::canDelete($invoice), 403);
                            $invoice->delete();
                        });
                        $action->success();
                    })->cancelParentActions()];
            })
            ->mutateRecordDataUsing(fn (array $data, Invoice $record): array => [...$data, '_revision' => $record->editRevision()])
            ->form(fn (Form $form) => $form->columns(['default' => 1, 'md' => 2])->schema([
                Forms\Components\Hidden::make('_revision')->required(),
                Forms\Components\Select::make('status')->label('Status')->live()
                    ->options(fn (Invoice $record) => $record->statusOptionsFor(auth()->user()))
                    ->disabled(fn (Invoice $record) => $record->isDraft() && ! (auth()->user()?->role?->canIssueInvoice() ?? false))
                    ->required(),
                Forms\Components\DatePicker::make('jatuh_tempo')->label('Jatuh tempo'),
                Forms\Components\TextInput::make('diskon')->label('Diskon')->prefix('Rp')->numeric()->minValue(0)
                    ->disabled(fn (Invoice $record) => ! $record->isDraft())->live(debounce: 0),
                Forms\Components\Placeholder::make('tax_formula')->label('PPN')
                    ->content(fn (Invoice $record) => $record->isDraft() ? 'Dihitung otomatis dari subtotal setelah diskon, memakai tarif dan faktor DPP pada invoice.' : 'Nominal terkunci. Koreksi memerlukan pembukaan kembali oleh Supervisor.')->columnSpanFull(),
                Forms\Components\Textarea::make('correction_reason')->label('Alasan koreksi')
                    ->visible(fn (Forms\Get $get, Invoice $record) => array_search($get('status'), Invoice::STATUS_FLOW, true) < array_search($record->status, Invoice::STATUS_FLOW, true))
                    ->required()->minLength(5)->maxLength(1000)->columnSpanFull(),
                Forms\Components\View::make('filament.invoices.quick-edit-totals')->columnSpanFull()
                    ->viewData(fn (Forms\Get $get, Invoice $record) => ['invoice' => $record, 'amounts' => static::preview($record, [
                        'diskon' => $get('diskon'), 'status' => $get('status'),
                    ])]),
            ]))
            ->databaseTransaction()
            ->using(function (Invoice $record, array $data, $livewire): Invoice {
                // Re-read under lock: a stale form cannot adjust an issued invoice.
                return app(StockReservationService::class)->run($record->customer_id, function () use ($record, $data, $livewire) {
                    $invoice = Invoice::query()->lockForUpdate()->findOrFail($record->getKey());
                    abort_unless(InvoiceResource::canEdit($invoice), 403);
                    $form = $livewire instanceof HasTable ? $livewire->getMountedTableActionForm() : $livewire->getMountedActionForm();
                    if (! hash_equals($invoice->editRevision(), (string) ($data['_revision'] ?? ''))) {
                        throw ValidationException::withMessages([$form->getStatePath().'.status' => 'Invoice berubah sejak form dibuka. Tutup lalu buka kembali untuk meninjau nilai terbaru. Isian Anda belum disimpan.']);
                    }
                    $status = $data['status'] ?? $invoice->status;
                    if (! $invoice->canTransitionTo($status, auth()->user())) {
                        $form = $livewire instanceof HasTable ? $livewire->getMountedTableActionForm() : $livewire->getMountedActionForm();
                        throw ValidationException::withMessages([$form->getStatePath().'.status' => 'Perubahan status ini tidak diizinkan.']);
                    }
                    try {
                        $invoice->validateCorrectionReason($status, $data['correction_reason'] ?? null);
                    } catch (ValidationException $error) {
                        throw ValidationException::withMessages([$form->getStatePath().'.correction_reason' => $error->errors()['correction_reason']]);
                    }
                    $beforeAmounts = $invoice->billingAuditSnapshot();
                    $before = $invoice->status;
                    $draft = $invoice->isDraft();
                    if ($draft) {
                        $invoice->fill(['diskon' => $data['diskon'] ?? 0] + $invoice->snapshotPpnFromSetting());
                        try {
                            $invoice->save();
                            $invoice->recalculateTotals();
                        } catch (ValidationException $error) {
                            throw ValidationException::withMessages(collect($error->errors())->mapWithKeys(fn ($messages, $key) => [$form->getStatePath().'.'.$key => $messages])->all());
                        }
                    }
                    if ($before === 'draft' && $status === 'terbit') {
                        try {
                            app(MonthlyInvoiceService::class)->assertReadyToIssue($invoice);
                        } catch (ValidationException $error) {
                            throw ValidationException::withMessages([$form->getStatePath().'.status' => $error->errors()['status']]);
                        }
                    }
                    $invoice->update(['jatuh_tempo' => $data['jatuh_tempo'] ?? null, 'status' => $status]);
                    if ($before !== 'draft' && $status === 'draft') {
                        $invoice->recalculateTotals();
                    }
                    if ($before !== $status) {
                        ActivityLogger::record('invoicing.ubah_status', 'invoices', $invoice->id, [
                            'reason' => $data['correction_reason'] ?? null, 'before' => $beforeAmounts, 'after' => $invoice->billingAuditSnapshot(),
                        ]);
                        $livewire->dispatch('invoice-status-updated', invoiceId: $invoice->id);
                    }

                    return $invoice;
                });
            })
            ->after(function ($livewire): void {
                if ($livewire instanceof HasTable) {
                    $livewire->flushCachedTableRecords();
                }
                unset($livewire->filteredStatusCounts, $livewire->statusSummary, $livewire->rows, $livewire->summaryRows, $livewire->visibleRows, $livewire->selectedPreview);
            });
    }

    /** Display only; saving always uses Invoice::recalculateTotals(). */
    public static function preview(Invoice $invoice, array $data): array
    {
        if (! $invoice->isDraft() && ($data['status'] ?? $invoice->status) !== 'draft') {
            return ['subtotal' => (float) $invoice->subtotal, 'diskon' => (float) $invoice->diskon, 'ppn' => (float) $invoice->ppn, 'total' => (float) $invoice->total];
        }
        $discount = $invoice->isDraft() && is_numeric($data['diskon'] ?? null) ? (float) $data['diskon'] : (float) $invoice->diskon;
        // Keep invalid in-progress input visible; save performs strict amount validation.
        $subtotal = (float) $invoice->lines()->sum('jumlah');
        $amounts = $invoice->automaticAmounts(max(0, min($subtotal, $discount)));

        return array_intersect_key($amounts, array_flip(['subtotal', 'diskon', 'ppn', 'total']));
    }
}
