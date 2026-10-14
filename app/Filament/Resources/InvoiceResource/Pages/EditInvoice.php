<?php

namespace App\Filament\Resources\InvoiceResource\Pages;

use App\Filament\Resources\InvoiceResource;
use App\Services\ActivityLogger;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Validation\ValidationException;

class EditInvoice extends EditRecord
{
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
                'data.status' => 'Perubahan status ini tidak diizinkan (hanya maju satu langkah; membuka kembali khusus Supervisor).',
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
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
