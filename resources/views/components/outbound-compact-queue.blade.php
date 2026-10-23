@props(['queue', 'mode' => 'pick'])
<div class="wms-compact-queue" x-data="{ selected: null }">
    <ul class="wms-compact-queue-list" aria-label="{{ $mode === 'pick' ? 'Cage menunggu pengambilan' : 'Cage menunggu keluar gudang' }}">
        @foreach ($queue as $item)
            <li wire:key="compact-{{ $mode }}-{{ $item->id }}">
                <button type="button" class="wms-compact-queue-row" @click="selected = selected === {{ $item->id }} ? null : {{ $item->id }}" :aria-expanded="selected === {{ $item->id }}" aria-controls="queue-detail-{{ $mode }}-{{ $item->id }}">
                    <span><strong>{{ $item->cage->cage_id }}</strong><span class="wms-compact-queue-meta">{{ $item->cage->product->kode }} · @if($mode === 'pick'){{ \App\Support\LocationCode::html($item->cage->location?->kode ?? '—') }}@else Siap verifikasi @endif</span></span>
                    <span class="wms-compact-queue-value">{{ $mode === 'pick' ? $item->dus_rencana.' dus' : $item->picked_at?->format('H:i:s') }}<span class="wms-compact-queue-meta" x-text="selected === {{ $item->id }} ? 'Tutup detail' : 'Lihat detail'">Lihat detail</span></span>
                </button>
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
