<x-filament-panels::page>
    @vite('resources/js/outbound-label-print.js')
    <x-outbound-tabs active="work" />
    <outbound-label-print class="wms-outbound-work block" data-component-id="{{ $this->getId() }}" @if(!$orderId) wire:poll.15s @endif>
        @if($this->waitingWeighRows->isNotEmpty())
            <section class="kent-gateout-reminder wms-weigh-queue mb-4" aria-label="Menunggu timbang" wire:key="waiting-weigh-queue">
                <details open wire:ignore.self>
                    <summary class="kent-gateout-trigger cursor-pointer">
                        <x-filament::icon icon="heroicon-o-scale" class="kent-gateout-icon" aria-hidden="true" />
                        <span class="kent-gateout-title">Menunggu timbang ({{ $this->waitingWeighRows->count() }})</span>
                        <x-filament::icon icon="heroicon-m-chevron-down" class="kent-gateout-chevron" aria-hidden="true" />
                    </summary>
                    <ul class="kent-gateout-details">
                        @foreach($this->waitingWeighRows as $row)
                            <li wire:key="waiting-weigh-{{ $row->pick_id }}" class="wms-weigh-row grid items-center gap-x-3">
                                <strong class="wms-weigh-cage"><span class="sr-only">Cage </span>{{ $row->cage_code }}</strong>
                                <span class="wms-weigh-order"><span class="sr-only">No. order </span>{{ $row->order_no }}</span>
                                <span class="wms-weigh-sku"><span class="sr-only">SKU </span>{{ $row->sku }}</span>
                                <span class="wms-weigh-quantity text-end"><span class="sr-only">Rencana ambil </span>{{ \Illuminate\Support\Number::format($row->planned_cartons ?? $row->planned_kg, maxPrecision: 2, locale: 'id') }} {{ $row->planned_cartons === null ? 'kg' : 'dus' }}</span>
                                <x-filament::link tag="button" size="sm" weight="medium" icon="heroicon-m-arrow-right" icon-position="after"
                                    class="wms-weigh-action justify-self-end" aria-label="Timbang cage {{ $row->cage_code }}" aria-haspopup="dialog"
                                    wire:click="mountAction('weighWaiting', {pick: {{ $row->pick_id }}})">Timbang</x-filament::link>
                            </li>
                        @endforeach
                    </ul>
                </details>
            </section>
        @endif
        @if($this->currentOrder && !$this->currentOrder->dock_finalization && $this->currentOrder->hasConfirmedPicks())
            <p class="wms-outbound-notice">Transaksi ini menggunakan alur lama. Pengambilan yang sudah tercatat tetap dipertahankan. <a href="{{ \App\Filament\Pages\ScanGateOut::getUrl() }}" wire:navigate>Rekonsiliasi keluar melalui Admin →</a></p>
        @endif
        @if($lastLabel)
            <section class="wms-dispatch-success" aria-label="Label sisa cage">
                <span>Label sisa {{ $lastLabel['code'] }} · {{ $lastLabel['receipt_number'] }}</span>
                <x-filament::button type="button" color="gray" size="sm" data-reprint-url="{{ $lastLabel['url'] }}">Cetak ulang label</x-filament::button>
                <a href="{{ $lastLabel['pdf_url'] }}" target="_blank">Unduh label</a>
            </section>
        @endif
        <p data-print-status role="status" wire:ignore hidden></p>
        @include('filament.outbound.sundries')
        <div class="wms-dispatch-layout">
            <div class="wms-dispatch-fields">
                <form id="outbound-order-form" wire:submit="save" novalidate>
                    {{ $this->form }}
                </form>
                @include('filament.outbound.dispatch-tasks')
            </div>
            @include('filament.outbound.dispatch-preview')
        </div>
        <div wire:ignore data-label-frame></div>
    </outbound-label-print>
    <x-filament-actions::modals />
</x-filament-panels::page>
