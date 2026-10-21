@php($order = $getRecord())
@php($preview = $preview ?? false)
<div class="kent-order-cage-list" data-cage-mode="{{ $preview ? 'preview' : 'edit' }}">
    @unless ($preview)
    <div class="kent-order-cage-actions">
        <x-filament::button icon="heroicon-o-plus" wire:click="mountTableAction('tambahCage', '{{ $order->id }}')" wire:loading.attr="disabled">Tambah Cage</x-filament::button>
    </div>
    @endunless
    @forelse ($order->cages()->with(['cageAsset', 'product', 'location'])->latest('id')->get() as $cage)
        <button type="button" class="kent-order-cage-row" x-on:click="$dispatch('open-record-drawer', { kind: 'cage', id: {{ $cage->id }} })">
            <span class="kent-order-cage-main"><strong>{{ $cage->cage_id }}</strong><span>{{ $cage->product?->kode ?? '—' }} · {{ $cage->jumlah_dus_awal }} dus</span></span>
            <span class="kent-order-cage-meta"><span @class(['kent-order-cage-status', 'kent-order-cage-status-'.$cage->status->value])>{{ $cage->status->label() }}</span><span class="kent-order-cage-location">{{ $cage->location?->kode ?? 'Belum ditempatkan' }}</span></span>
        </button>
    @empty
        <p class="kent-order-cage-empty">Belum ada cage dalam order ini.</p>
    @endforelse
</div>
