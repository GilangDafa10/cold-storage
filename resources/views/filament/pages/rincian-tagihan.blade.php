<x-filament-panels::page>
    <x-invoicing-tabs active="rincian-tagihan" />
    <div class="kent-charge-page">
        <label class="kent-charge-invoice-picker"><span class="sr-only">Pilih invoice</span><select x-on:change="window.location.assign(@js(\App\Filament\Pages\RincianTagihan::getUrl()) + '?invoice=' + encodeURIComponent($event.target.value))" aria-label="Pilih invoice">
            @foreach($this->invoiceOptions as $option)<option value="{{ $option->id }}" @selected($invoiceId === $option->id)>{{ $option->no }} · {{ $option->customer?->nama }}</option>@endforeach
        </select><x-heroicon-m-chevron-down aria-hidden="true" /></label>
        @if($invoice = $this->selectedInvoice)
            <section class="kent-charge-invoice-context" aria-label="Ringkasan invoice terpilih">
                <div><h2>{{ $invoice->customer?->nama }}</h2><p>{{ $invoice->no }} · {{ $invoice->billing_month?->translatedFormat('F Y') ?? $invoice->periode_awal?->format('d/m/Y') }}</p></div>
                <x-filament::badge :color="match($invoice->status) { 'terbit' => 'warning', 'lunas' => 'success', default => 'gray' }">{{ ucfirst($invoice->status) }}</x-filament::badge>
                <dl>@foreach(['subtotal' => 'Subtotal', 'diskon' => 'Diskon', 'ppn' => 'PPN', 'total' => 'Total'] as $field => $label)<div><dt>{{ $label }}</dt><dd>Rp {{ number_format($invoice->$field, 0, ',', '.') }}</dd></div>@endforeach</dl>
            </section>
            @livewire(\App\Filament\Resources\InvoiceResource\RelationManagers\LinesRelationManager::class, ['ownerRecord' => $invoice, 'pageClass' => \App\Filament\Resources\InvoiceResource\Pages\EditInvoice::class, 'fullTable' => true], key('invoice-charge-page-'.$invoice->id))
        @else
            <p class="kent-charge-page-empty">Belum ada invoice. Buat invoice melalui Daftar Invoice terlebih dahulu.</p>
        @endif
    </div>
</x-filament-panels::page>
