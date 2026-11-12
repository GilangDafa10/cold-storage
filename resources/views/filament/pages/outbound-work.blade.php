<x-filament-panels::page>
    @vite('resources/js/outbound-label-print.js')
    <x-outbound-tabs active="work" />
    <outbound-label-print class="wms-outbound-work block" data-component-id="{{ $this->getId() }}">
        @if($orderId)
            <div class="wms-dispatch-order-heading"><span>{{ $this->currentOrder?->no }}</span><x-filament::button color="gray" outlined wire:click="newOrder">Outbound baru</x-filament::button></div>
        @endif
        @if($this->currentOrder && !$this->currentOrder->dock_finalization && $this->currentOrder->hasConfirmedPicks())
            <p class="wms-outbound-notice">Transaksi ini menggunakan alur lama. Pengambilan yang sudah tercatat tetap dipertahankan. <a href="{{ \App\Filament\Pages\ScanGateOut::getUrl() }}" wire:navigate>Rekonsiliasi keluar melalui Admin →</a></p>
        @endif
        @if($saveMessage)<p class="wms-dispatch-success" role="status" data-testid="outbound-save-success">{{ $saveMessage }}</p>@endif
        @if($lastLabel)
            <section class="wms-dispatch-success" aria-label="Label sisa cage">
                <span>Label sisa {{ $lastLabel['code'] }} · {{ $lastLabel['receipt_number'] }}</span>
                <x-filament::button type="button" color="gray" size="sm" data-reprint-url="{{ $lastLabel['url'] }}">Cetak ulang label</x-filament::button>
                <a href="{{ $lastLabel['pdf_url'] }}" target="_blank">Unduh label</a>
            </section>
        @endif
        <p data-print-status role="status" wire:ignore hidden></p>
        @include('filament.order-sundries')
        <form wire:submit="save" class="wms-dispatch-layout" novalidate>
            <div class="wms-dispatch-fields">
                {{ $this->form }}
                @include('filament.outbound.dispatch-tasks')
            </div>
            @include('filament.outbound.dispatch-preview')
        </form>
        <div wire:ignore data-label-frame></div>
    </outbound-label-print>
    <x-filament-actions::modals />
</x-filament-panels::page>
