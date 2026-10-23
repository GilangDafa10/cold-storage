@php($invoice = $getRecord())
<div class="kent-invoice-edit-identity">
    <div><strong>{{ $invoice?->customer?->nama ?? '—' }}</strong><span>{{ $invoice?->metode ?? '—' }}</span></div>
    <x-filament::badge :color="match($invoice?->status) { 'terbit' => 'warning', 'lunas' => 'success', default => 'gray' }">{{ ucfirst($invoice?->status ?? 'draft') }}</x-filament::badge>
</div>
