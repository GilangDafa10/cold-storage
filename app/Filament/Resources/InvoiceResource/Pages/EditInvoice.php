<?php

namespace App\Filament\Resources\InvoiceResource\Pages;

use App\Filament\Resources\InvoiceResource;
use App\Services\ActivityLogger;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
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

    protected function afterSave(): void
    {
        if ($this->statusSebelum !== null && $this->statusSebelum !== $this->getRecord()->status) {
            ActivityLogger::record('invoicing.ubah_status', 'invoices', $this->getRecord()->id);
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
