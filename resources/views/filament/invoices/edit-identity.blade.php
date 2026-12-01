@php($invoice = $getRecord())
<div class="kent-invoice-edit-identity">
    <div><strong><x-table-value :value="$invoice?->customer?->nama" /></strong><span><x-table-value :value="$invoice?->metode" /></span></div>
    <x-filament::badge :color="match($invoice?->status) { 'terbit' => 'warning', 'lunas' => 'success', default => 'gray' }">{{ ucfirst($invoice?->status ?? 'draft') }}</x-filament::badge>
</div>
