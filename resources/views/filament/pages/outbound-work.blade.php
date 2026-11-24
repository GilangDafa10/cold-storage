<x-filament-panels::page>
    @vite('resources/js/outbound-label-print.js')
    <x-outbound-tabs active="work" />
    <outbound-label-print class="wms-outbound-work block" data-component-id="{{ $this->getId() }}" @if(!$orderId) wire:poll.15s @endif>
        @if($this->waitingWeighRows->isNotEmpty())
            <x-filament::section heading="Menunggu timbang" aria-label="Menunggu timbang" class="mb-4" compact>
                <ul class="divide-y divide-gray-200">
                    @foreach($this->waitingWeighRows as $row)
                        <li wire:key="waiting-weigh-{{ $row->pick_id }}" class="flex items-center justify-between gap-3 py-2">
                            <div class="min-w-0">
                                <strong>{{ $row->cage_code }}</strong>
                                <p class="text-sm text-gray-500">{{ $row->order_no }} · {{ $row->sku }} · {{ \Illuminate\Support\Number::format($row->planned_cartons ?? $row->planned_kg, maxPrecision: 2, locale: 'id') }} {{ $row->planned_cartons === null ? 'kg' : 'dus' }}</p>
                            </div>
                            <x-filament::button type="button" size="sm" wire:click="mountAction('weighWaiting', {pick: {{ $row->pick_id }}})">Timbang</x-filament::button>
                        </li>
                    @endforeach
                </ul>
            </x-filament::section>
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
