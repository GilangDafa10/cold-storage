<x-filament-panels::page>
    <x-outbound-tabs active="work" />
    <div class="wms-outbound-work">
        @if($orderId)
            <div class="wms-dispatch-order-heading"><span>{{ $this->currentOrder?->no }}</span><x-filament::button color="gray" outlined wire:click="newOrder">Outbound baru</x-filament::button></div>
        @endif
        @if($this->currentOrder && !$this->currentOrder->dock_finalization && $this->currentOrder->hasConfirmedPicks())
            <p class="wms-outbound-notice">Transaksi ini menggunakan alur lama. Pengambilan yang sudah tercatat tetap dipertahankan. <a href="{{ \App\Filament\Pages\ScanGateOut::getUrl() }}" wire:navigate>Rekonsiliasi keluar melalui Admin →</a></p>
        @endif
        @if($saveMessage)<p class="wms-dispatch-success" role="status" data-testid="outbound-save-success">{{ $saveMessage }}</p>@endif
        <form wire:submit="save" class="wms-dispatch-layout" novalidate>
            <div class="wms-dispatch-fields">
                {{ $this->form }}
                @include('filament.outbound.dispatch-tasks')
            </div>
            @include('filament.outbound.dispatch-preview')
        </form>
    </div>
    <x-filament-actions::modals />
</x-filament-panels::page>
