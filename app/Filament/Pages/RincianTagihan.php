<?php

namespace App\Filament\Pages;

use App\Filament\Resources\InvoiceResource;
use App\Filament\Support\CompanyIdentityWarning;
use App\Models\Customer;
use App\Models\Invoice;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;

class RincianTagihan extends Page
{
    protected static ?string $slug = 'invoice-charges';

    protected static ?string $title = 'Rincian Tagihan';

    protected static string $view = 'filament.pages.rincian-tagihan';

    protected array $extraBodyAttributes = ['class' => 'wms-invoice-screen kent-charge-screen'];

    #[Url(as: 'invoice')]
    public ?int $invoiceId = null;

    #[Url(as: 'company')]
    public ?int $customerId = null;

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function canAccess(): bool
    {
        return InvoiceResource::canViewAny();
    }

    public function mount(): void
    {
        if ($this->invoiceId === null && $this->customerId === null) {
            $this->invoiceId = InvoiceResource::getEloquentQuery()->latest('id')->value('id');
        }
        if ($this->invoiceId !== null) {
            $invoice = InvoiceResource::getEloquentQuery()->find($this->invoiceId);
            abort_unless($invoice, 404);
            abort_unless(InvoiceResource::canView($invoice), 403);
            abort_if($this->customerId !== null && $this->customerId !== $invoice->customer_id, 404);
            $this->customerId = $invoice->customer_id;
        }
        $this->validateCustomer();
        $this->selectedInvoice;
    }

    #[Computed]
    public function selectedInvoice(): ?Invoice
    {
        if (! $this->invoiceId) {
            return null;
        }
        $invoice = InvoiceResource::getEloquentQuery()->with('customer')
            ->where('customer_id', $this->customerId)->find($this->invoiceId);
        abort_unless($invoice, 404);
        abort_unless(InvoiceResource::canView($invoice), 403);

        return $invoice;
    }

    #[Computed]
    public function invoiceOptions(): Collection
    {
        if ($this->customerId === null) {
            return collect();
        }

        return InvoiceResource::getEloquentQuery()->where('customer_id', $this->customerId)
            ->latest('id')->get(['id', 'customer_id', 'no']);
    }

    #[Computed]
    public function companyOptions(): Collection
    {
        return Customer::query()->whereIn('id', InvoiceResource::getEloquentQuery()->select('customer_id'))
            ->orderBy('nama')->get(['id', 'nama']);
    }

    public function updatedCustomerId(): void
    {
        $this->invoiceId = null;
        unset($this->selectedInvoice, $this->invoiceOptions);
        $this->validateCustomer();
    }

    public function updatedInvoiceId(): void
    {
        unset($this->selectedInvoice);
        $this->selectedInvoice;
    }

    protected function validateCustomer(): void
    {
        if ($this->customerId !== null) {
            abort_unless(Customer::whereKey($this->customerId)->exists(), 404);
        }
    }

    public function getSubheading(): ?string
    {
        return 'Periksa layanan, periode, dan nominal tagihan pada invoice terpilih.';
    }

    #[On('invoice-lines-updated')]
    public function refreshTotals(int $invoiceId): void
    {
        if ($invoiceId === $this->invoiceId) {
            unset($this->selectedInvoice);
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportCharges')->label('Ekspor')->icon('heroicon-o-arrow-down-tray')->color('primary')
                ->visible(fn () => $this->selectedInvoice !== null)
                ->alpineClickHandler(fn () => $this->chargeActionHandler('exportExcel')),
            Action::make('invoiceDocument')->label('Print')->icon('heroicon-o-printer')->color('warning')
                ->visible(fn () => $this->selectedInvoice !== null)
                ->url(fn () => $this->selectedInvoice ? route('invoices.print', $this->selectedInvoice) : null)->openUrlInNewTab()
                ->requiresConfirmation(fn () => CompanyIdentityWarning::isIncomplete())
                ->modalHeading(fn () => CompanyIdentityWarning::isIncomplete() ? CompanyIdentityWarning::modalHeading() : null)
                ->modalDescription(fn () => CompanyIdentityWarning::isIncomplete() ? CompanyIdentityWarning::modalDescription() : null)
                ->modalSubmitActionLabel('Tetap Cetak'),
            Action::make('createCharge')->label('Baris Manual')->icon('heroicon-o-plus')
                ->visible(fn () => $this->selectedInvoice?->isDraft() && (auth()->user()?->role?->canAdjustInvoiceCharges() ?? false))
                ->alpineClickHandler(fn () => $this->chargeActionHandler('create')),
        ];
    }

    protected function chargeActionHandler(string $action): string
    {
        return '$dispatch("invoice-charge-action", '.json_encode([
            'invoiceId' => $this->invoiceId,
            'actionName' => $action,
        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT).')';
    }
}
