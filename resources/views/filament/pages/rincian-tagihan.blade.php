<x-filament-panels::page>
    <invoice-read-feedback>
    @include('filament.partials.invoice-feedback')
    <x-invoicing-tabs active="rincian-tagihan" />
    <div class="kent-charge-page">
        <div class="kent-charge-selectors" role="group" aria-label="Pilih perusahaan lalu nomor invoice">
            <label class="kent-charge-picker"><span>Perusahaan</span><div class="kent-charge-picker-control">
                <select wire:model.live="customerId" aria-label="Perusahaan" wire:loading.attr="disabled" wire:target="customerId,invoiceId">
                    <option value="">Pilih perusahaan</option>
                    @foreach($this->companyOptions as $option)<option value="{{ $option->id }}" @selected($customerId === $option->id)>{{ $option->nama }}</option>@endforeach
                </select><x-heroicon-m-chevron-down aria-hidden="true" />
            </div></label>
            <label class="kent-charge-picker"><span>Nomor invoice</span><div class="kent-charge-picker-control">
                <select wire:model.live="invoiceId" aria-label="Nomor invoice" @disabled($customerId === null) wire:loading.attr="disabled" wire:target="customerId,invoiceId">
                    <option value="">{{ $customerId === null ? 'Pilih perusahaan dahulu' : 'Pilih nomor invoice' }}</option>
                    @foreach($this->invoiceOptions as $option)<option value="{{ $option->id }}" @selected($invoiceId === $option->id)>{{ $option->no }}</option>@endforeach
                </select><x-heroicon-m-chevron-down aria-hidden="true" />
            </div></label>
        </div>
        @if($invoice = $this->selectedInvoice)
            <section class="kent-charge-invoice-context" aria-label="Ringkasan invoice terpilih">
                <div class="kent-charge-context-details">
                    <div class="kent-charge-period-status"><h2>{{ $invoice->billing_month?->translatedFormat('F Y') ?? $invoice->periode_awal?->translatedFormat('F Y') }}</h2>
                        <x-filament::badge :color="match($invoice->status) { 'terbit' => 'warning', 'lunas' => 'success', default => 'gray' }">{{ ucfirst($invoice->status) }}</x-filament::badge>
                    </div>
                    <dl>@foreach(['subtotal' => 'Subtotal', 'diskon' => 'Diskon', 'ppn' => 'PPN'] as $field => $label)<div><dt>{{ $label }}</dt><dd>Rp {{ number_format($invoice->$field, 0, ',', '.') }}</dd></div>@endforeach
                        @if ($invoice->pph23Information() !== null)<div><dt>Informasi PPh 23 ({{ number_format($invoice->pph23_rate, 2, ',', '.') }}%) — tidak mengurangi total</dt><dd>Rp {{ number_format($invoice->pph23Information(), 0, ',', '.') }}</dd></div>@endif
                    </dl>
                </div>
                <div class="kent-charge-context-total"><span>Total tagihan</span><strong>Rp {{ number_format($invoice->total, 0, ',', '.') }}</strong></div>
            </section>
            @livewire(\App\Filament\Resources\InvoiceResource\RelationManagers\LinesRelationManager::class, ['ownerRecord' => $invoice, 'pageClass' => \App\Filament\Resources\InvoiceResource\Pages\EditInvoice::class, 'fullTable' => true], key('invoice-charge-page-'.$invoice->id))
        @else
            <x-filament-tables::empty-state
                class="kent-charge-page-empty"
                role="status"
                icon="heroicon-o-document-text"
                :heading="$customerId === null ? 'Rincian tagihan belum dipilih' : ($this->invoiceOptions->isEmpty() ? 'Belum ada invoice' : 'Pilih nomor invoice')"
                :description="$customerId === null ? 'Pilih perusahaan, lalu pilih nomor invoice untuk melihat rincian tagihan.' : ($this->invoiceOptions->isEmpty() ? 'Belum ada invoice untuk perusahaan ini.' : 'Pilih nomor invoice untuk melihat rincian tagihan.')"
            />
        @endif
    </div>
    </invoice-read-feedback>
</x-filament-panels::page>
