@props(['queue', 'mode' => 'pick', 'showWaitTime' => false, 'detailModal' => false])
@php
    $waitWarningMinutes = $showWaitTime ? app(\App\Services\PendingGateOutService::class)->warningMinutes() : null;
    $eligibility = app(\App\Services\StockEligibilityService::class);
    $expiryWarningDate = today()->addDays(7)->toDateString();
@endphp
<div class="wms-compact-queue" x-data="{ selected: null }" @if($showWaitTime) wire:poll.60s.visible @endif
    @if($detailModal) @gate-tab-changed.window="if (selected !== null) $dispatch('close-modal', { id: 'gate-waiting-' + selected }); selected = null" @endif>
    @if($detailModal)
        <ul class="wms-gate-wait-list" aria-label="Cage menunggu keluar gudang">
            @foreach($queue as $item)
                @php
                    $waitMinutes = (int) floor(max(0, $item->picked_at?->diffInSeconds(now(), false) ?? 0) / 60);
                    $waitLabel = $waitMinutes < 1 ? '<1 menit' : ($waitMinutes < 60 ? $waitMinutes.' menit' : intdiv($waitMinutes, 60).' jam'.($waitMinutes % 60 ? ' '.($waitMinutes % 60).' menit' : ''));
                    $overdue = $waitMinutes >= $waitWarningMinutes;
                    $expiryDate = $item->cage->expiry_date;
                    $expiryState = match (true) {
                        $expiryDate === null => 'unknown',
                        $eligibility->isExpired($item->cage) => 'expired',
                        $expiryDate->toDateString() <= $expiryWarningDate => 'near',
                        default => 'valid',
                    };
                    $expiryLabel = match ($expiryState) {
                        'expired' => 'Kedaluwarsa',
                        'near' => 'Mendekati expiry',
                        'valid' => 'Belum lewat',
                        default => 'Tanggal tidak tercatat',
                    };
                @endphp
                <li wire:key="gate-waiting-card-{{ $item->id }}">
                    <button type="button" class="wms-gate-wait-card" @click="selected = {{ $item->id }}; $dispatch('open-modal', { id: 'gate-waiting-{{ $item->id }}' })" aria-haspopup="dialog" aria-controls="gate-waiting-{{ $item->id }}">
                        <span class="wms-gate-wait-card-heading"><strong>{{ $item->cage->cage_id }}</strong><span>Siap verifikasi</span></span>
                        <span class="wms-gate-wait-card-customer">{{ $item->cage->customer->nama }}</span>
                        <span class="wms-gate-wait-card-product">{{ $item->cage->product->kode }} · {{ $item->actualQuantity() }} {{ $item->quantityUnit() }}</span>
                        <span class="wms-gate-wait-card-footer"><span><x-heroicon-o-clock />{{ $item->picked_at?->format('d/m/Y H:i') }}</span><x-heroicon-o-arrow-right /></span>
                    </button>
                    <x-filament::modal :id="'gate-waiting-'.$item->id" width="lg" sticky-header :extra-modal-window-attribute-bag="new \Illuminate\View\ComponentAttributeBag(['id' => 'gate-waiting-'.$item->id, 'class' => 'wms-gate-wait-modal'])">
                        <x-slot name="heading">Detail keluar gudang</x-slot>
                        <div class="wms-gate-wait-detail">
                            <strong class="wms-gate-wait-code">{{ $item->cage->cage_id }}</strong>
                            <dl>
                                <div><dt>Pelanggan</dt><dd>{{ $item->cage->customer->nama }}</dd></div>
                                <div><dt>Outbound</dt><dd>{{ $item->outboundOrder->no }}</dd></div>
                                <div><dt>SKU</dt><dd>{{ $item->cage->product->kode }}</dd></div>
                                <div><dt>Jumlah keluar</dt><dd>{{ $item->actualQuantity() }} {{ $item->quantityUnit() }}</dd></div>
                                <div><dt>Diambil</dt><dd>{{ $item->picked_at?->format('d/m/Y H:i:s') }}</dd></div>
                                <div><dt>Expiry</dt><dd>@if($expiryDate)<time datetime="{{ $expiryDate->toDateString() }}">{{ $expiryDate->format('d/m/Y') }}</time> - @endif<span class="wms-gate-expiry-status" data-expiry-state="{{ $expiryState }}">{{ $expiryLabel }}</span></dd></div>
                                <div><dt>Kondisi</dt><dd>{{ $item->cage->stock_status }}</dd></div>
                            </dl>
                            <aside @class(['wms-gate-wait-alert', 'is-overdue' => $overdue]) role="status">
                                <span @class(['wms-gate-wait-time', 'is-overdue' => $overdue])><x-heroicon-o-clock />Menunggu {{ $waitLabel }}@if($overdue)<span>· Perlu diperiksa</span>@endif</span>
                                @if($overdue)
                                    <strong>Belum konfirmasi keluar</strong>
                                    <p>Lewat {{ $waitWarningMinutes }} menit. Invoice ditahan sampai keluar dikonfirmasi.</p>
                                @endif
                            </aside>
                        </div>
                    </x-filament::modal>
                </li>
            @endforeach
        </ul>
    @else
    <ul class="wms-compact-queue-list" aria-label="{{ $mode === 'pick' ? 'Cage menunggu pengambilan' : 'Cage menunggu keluar gudang' }}">
        @foreach ($queue as $item)
            @php
                $waitMinutes = $showWaitTime ? (int) floor(max(0, $item->picked_at?->diffInSeconds(now(), false) ?? 0) / 60) : 0;
                $waitLabel = $waitMinutes < 1 ? '<1 menit' : ($waitMinutes < 60 ? $waitMinutes.' menit' : intdiv($waitMinutes, 60).' jam'.($waitMinutes % 60 ? ' '.($waitMinutes % 60).' menit' : ''));
            @endphp
            <li wire:key="compact-{{ $mode }}-{{ $item->id }}">
                <button type="button" class="wms-compact-queue-row" @click="selected = selected === {{ $item->id }} ? null : {{ $item->id }}" :aria-expanded="selected === {{ $item->id }}" aria-controls="queue-detail-{{ $mode }}-{{ $item->id }}">
                    <span><strong>{{ $item->cage->cage_id }}</strong><span class="wms-compact-queue-meta">{{ $item->cage->product->kode }} · @if($mode === 'pick'){{ \App\Support\LocationCode::html($item->cage->location?->kode ?? '—') }}@else Siap verifikasi @endif</span></span>
                    <span class="wms-compact-queue-value">{{ $mode === 'pick' ? $item->plannedQuantity().' '.$item->quantityUnit() : $item->picked_at?->format('H:i:s') }}<span class="wms-compact-queue-meta" x-text="selected === {{ $item->id }} ? 'Tutup detail' : 'Lihat detail'">Lihat detail</span></span>
                </button>
                @if($showWaitTime)
                    <span @class(['wms-gate-wait-time', 'is-overdue' => $waitMinutes >= $waitWarningMinutes]) title="Diambil {{ $item->picked_at?->format('d/m/Y H:i:s') }} · Batas peringatan {{ $waitWarningMinutes }} menit"><x-heroicon-o-clock />Menunggu {{ $waitLabel }}@if($waitMinutes >= $waitWarningMinutes)<span>· Perlu diperiksa</span>@endif</span>
                @endif
                @if(app(\App\Services\StockEligibilityService::class)->isExpired($item->cage))<p class="wms-outbound-error">Cage kedaluwarsa</p>@endif
            </li>
        @endforeach
    </ul>
    @foreach ($queue as $item)
        <section class="wms-compact-queue-detail" id="queue-detail-{{ $mode }}-{{ $item->id }}" x-show="selected === {{ $item->id }}" x-cloak wire:key="compact-detail-{{ $mode }}-{{ $item->id }}" aria-label="Detail cage {{ $item->cage->cage_id }}">
            <h3>{{ $item->cage->cage_id }}</h3>
            @include('filament.partials.cage-expiry', ['cage' => $item->cage])
            @if($mode === 'gate')
                <dl><div><dt>Pelanggan</dt><dd>{{ $item->cage->customer->nama }}</dd></div><div><dt>Outbound</dt><dd>{{ $item->outboundOrder->no }}</dd></div><div><dt>Diambil</dt><dd>{{ $item->picked_at?->format('d/m/Y H:i:s') }}</dd></div></dl>
                @if(auth()->user()->role->canRecordActualGateOut())<button type="button" wire:click="selectPending({{ $item->id }})" class="wms-compact-queue-action"><x-heroicon-o-clock />Catat Waktu Keluar</button>@endif
            @endif
        </section>
    @endforeach
    @endif
</div>
