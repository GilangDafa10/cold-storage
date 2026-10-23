@props(['queue', 'mode' => 'pick', 'showWaitTime' => false])
@php
    $waitWarningMinutes = $showWaitTime ? app(\App\Services\PendingGateOutService::class)->warningMinutes() : null;
@endphp
<div class="wms-compact-queue" x-data="{ selected: null }" @if($showWaitTime) wire:poll.60s.visible @endif>
    <ul class="wms-compact-queue-list" aria-label="{{ $mode === 'pick' ? 'Cage menunggu pengambilan' : 'Cage menunggu keluar gudang' }}">
        @foreach ($queue as $item)
            @php
                $waitMinutes = $showWaitTime ? (int) floor(max(0, $item->picked_at?->diffInSeconds(now(), false) ?? 0) / 60) : 0;
                $waitLabel = $waitMinutes < 1 ? '<1 menit' : ($waitMinutes < 60 ? $waitMinutes.' menit' : intdiv($waitMinutes, 60).' jam'.($waitMinutes % 60 ? ' '.($waitMinutes % 60).' menit' : ''));
            @endphp
            <li wire:key="compact-{{ $mode }}-{{ $item->id }}">
                <button type="button" class="wms-compact-queue-row" @click="selected = selected === {{ $item->id }} ? null : {{ $item->id }}" :aria-expanded="selected === {{ $item->id }}" aria-controls="queue-detail-{{ $mode }}-{{ $item->id }}">
                    <span><strong>{{ $item->cage->cage_id }}</strong><span class="wms-compact-queue-meta">{{ $item->cage->product->kode }} · @if($mode === 'pick'){{ \App\Support\LocationCode::html($item->cage->location?->kode ?? '—') }}@else Siap verifikasi @endif</span></span>
                    <span class="wms-compact-queue-value">{{ $mode === 'pick' ? $item->dus_rencana.' dus' : $item->picked_at?->format('H:i:s') }}<span class="wms-compact-queue-meta" x-text="selected === {{ $item->id }} ? 'Tutup detail' : 'Lihat detail'">Lihat detail</span></span>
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
</div>
