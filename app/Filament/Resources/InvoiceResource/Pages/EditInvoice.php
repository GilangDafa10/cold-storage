<?php

namespace App\Filament\Resources\InvoiceResource\Pages;

use App\Filament\Resources\InvoiceResource;
use App\Services\ActivityLogger;
use App\Services\MonthlyInvoiceService;
use App\Services\StockReservationService;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;

class EditInvoice extends EditRecord
{
    protected array $extraBodyAttributes = ['class' => 'wms-invoice-screen'];

    protected static string $view = 'filament.resources.invoice-resource.pages.edit-invoice';

    protected static string $resource = InvoiceResource::class;

    protected ?string $statusSebelum = null;

    public function getSubheading(): ?string
    {
        return 'Rincian qty, hari, periode, dan tarif tersedia pada Baris Tagihan di bawah.';
    }

    /**
     * Revisi C1: aturan DITEGAKKAN di sisi simpan -- request yang dimanipulasi
     * (opsi form di-bypass) tetap ditolak: transisi status tidak sah, dan
     * diskon pada invoice non-Draft diabaikan.
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $invoice = $this->getRecord();
        $this->statusSebelum = $invoice->status;

        if (isset($data['status']) && ! $invoice->canTransitionTo($data['status'], auth()->user())) {
            throw ValidationException::withMessages([
                'data.status' => 'Perubahan status ini tidak diizinkan. Penerbitan dan pembukaan kembali invoice hanya oleh Supervisor.',
            ]);
        }

        if (! $invoice->isDraft()) {
            unset($data['diskon']);
        }

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(StockReservationService::class)->run($record->customer_id, function () use ($record, $data): Model {
            $invoice = $record->newQuery()->lockForUpdate()->findOrFail($record->getKey());
            if (! $invoice->canTransitionTo($data['status'] ?? $invoice->status, auth()->user())) {
                throw ValidationException::withMessages(['data.status' => 'Perubahan status ini tidak diizinkan.']);
            }
            if (! $invoice->isDraft()) {
                unset($data['diskon'], $data['ppn'], $data['ppn_auto']);
            }
            $beforeAmounts = $invoice->billingAuditSnapshot();
            $beforeStatus = $invoice->status;
            $reason = $data['correction_reason'] ?? null;
            try {
                $invoice->validateCorrectionReason($data['status'] ?? $invoice->status, $reason);
            } catch (ValidationException $error) {
                throw ValidationException::withMessages(['data.correction_reason' => $error->errors()['correction_reason']]);
            }
            unset($data['correction_reason'], $data['ppn'], $data['ppn_auto'], $data['ppn_rate'], $data['dpp'], $data['dpp_numerator'], $data['dpp_denominator'], $data['subtotal'], $data['total']);
            if ($invoice->isDraft()) {
                $invoice->fill(['diskon' => $data['diskon'] ?? $invoice->diskon]);
                $invoice->recalculateTotals();
            }
            $invoice->fill($data);
            if ($invoice->getOriginal('status') === 'draft' && $invoice->status === 'terbit') {
                try {
                    app(MonthlyInvoiceService::class)->assertReadyToIssue($invoice);
                } catch (ValidationException $error) {
                    throw ValidationException::withMessages(['data.status' => $error->errors()['status']]);
                }
            }
            $invoice->save();
            if ($beforeStatus !== 'draft' && $invoice->isDraft()) {
                $invoice->recalculateTotals();
            }
            if ($beforeStatus !== $invoice->status) {
                ActivityLogger::record('invoicing.ubah_status', 'invoices', $invoice->id, [
                    'reason' => $reason, 'before' => $beforeAmounts, 'after' => $invoice->billingAuditSnapshot(),
                ]);
            }
            $this->record = $invoice;

            return $invoice;
        });
    }

    protected function afterSave(): void
    {
        $this->data['ppn'] = (float) $this->getRecord()->ppn;
        if ($this->statusSebelum !== null && $this->statusSebelum !== $this->getRecord()->status) {
            $this->dispatch('invoice-status-updated', invoiceId: $this->getRecord()->getKey());
        }
    }

    #[On('invoice-lines-updated')]
    public function refreshInvoiceSummary(int $invoiceId): void
    {
        if ($invoiceId !== $this->getRecord()->getKey()) {
            return;
        }

        // Refresh monetary displays without discarding unsaved dates or status.
        $this->record = $this->getRecord()->fresh();
        $this->form->model($this->record);
        $this->data['ppn'] = (float) $this->getRecord()->ppn;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('daftarInvoice')
                ->label('Daftar Invoice')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->url(InvoiceResource::getUrl()),
            Actions\DeleteAction::make(),
        ];
    }
}
