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
                Forms\Components\Select::make('status')->label('Status')
                    ->options(fn (Invoice $record) => $record->statusOptionsFor(auth()->user()))
                    ->disabled(fn (Invoice $record) => $record->isDraft() && ! (auth()->user()?->role?->canIssueInvoice() ?? false))
                    ->required(),
                Forms\Components\DatePicker::make('jatuh_tempo')->label('Jatuh tempo'),
                Forms\Components\TextInput::make('diskon')->label('Diskon')->prefix('Rp')->numeric()->minValue(0)
                    ->disabled(fn (Invoice $record) => ! $record->isDraft())->live(debounce: 0),
                Forms\Components\Toggle::make('ppn_auto')->label('PPN otomatis')->inline(false)
                    ->disabled(fn (Invoice $record) => ! $record->isDraft())->live()
                    ->afterStateUpdated(fn (Forms\Set $set) => $set('ppn', 0)),
                Forms\Components\TextInput::make('ppn')->label('PPN manual')->prefix('Rp')->numeric()->minValue(0)
                    ->visible(fn (Forms\Get $get) => ! $get('ppn_auto'))
                    ->disabled(fn (Invoice $record) => ! $record->isDraft())->live(debounce: 0)->columnSpanFull(),
                Forms\Components\View::make('filament.invoices.quick-edit-totals')->columnSpanFull()
                    ->viewData(fn (Forms\Get $get, Invoice $record) => ['invoice' => $record, 'amounts' => static::preview($record, [
                        'diskon' => $get('diskon'), 'ppn_auto' => $get('ppn_auto'), 'ppn' => $get('ppn'),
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
                    $before = $invoice->status;
                    $draft = $invoice->isDraft();
                    if ($draft) {
                        $auto = (bool) ($data['ppn_auto'] ?? $invoice->ppn_auto);
                        $invoice->fill(['diskon' => $data['diskon'] ?? 0] + ($auto
                            ? $invoice->snapshotPpnFromSetting()
                            : ['ppn_auto' => false, 'ppn' => $data['ppn'] ?? 0]));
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
                    if ($before !== $status) {
                        ActivityLogger::record('invoicing.ubah_status', 'invoices', $invoice->id);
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
        if (! $invoice->isDraft()) {
            return ['subtotal' => (float) $invoice->subtotal, 'diskon' => (float) $invoice->diskon, 'ppn' => (float) $invoice->ppn, 'total' => (float) $invoice->total];
        }
        $subtotal = (float) $invoice->lines()->sum('jumlah');
        $discount = is_numeric($data['diskon'] ?? null) ? (float) $data['diskon'] : 0;
        $basis = $subtotal - $discount;
        $auto = (bool) ($data['ppn_auto'] ?? false);
        $tax = is_numeric($data['ppn'] ?? null) ? (float) $data['ppn'] : 0;
        if ($auto) {
            $snapshot = $invoice->snapshotPpnFromSetting();
            $dpp = round($basis * $snapshot['dpp_numerator'] / max(1, $snapshot['dpp_denominator']));
            $tax = round($dpp * (float) $snapshot['ppn_rate'] / 100);
        }

        return ['subtotal' => $subtotal, 'diskon' => $discount, 'ppn' => $tax, 'total' => $auto ? round($basis + $tax) : $basis + $tax];
    }
}
