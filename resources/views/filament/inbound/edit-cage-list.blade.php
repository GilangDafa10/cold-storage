@php($order = $getRecord())
@php($preview = $preview ?? false)
<div class="kent-order-cage-list" data-cage-mode="{{ $preview ? 'preview' : 'edit' }}">
    @unless ($preview)
    <div class="kent-order-cage-actions">
        <x-filament::button icon="heroicon-o-plus" tag="a" :href="\App\Filament\Pages\InboundWork::getUrl(['order' => $order->id])" wire:navigate>Lanjutkan di Kerja</x-filament::button>
    </div>
    @endunless
    @forelse ($order->cages()->with(['cageAsset', 'product', 'location'])->latest('id')->get() as $cage)
        <div class="kent-order-cage-row">
            <div class="kent-order-cage-main">
                <strong>{{ $cage->cage_id }}</strong>
                <span class="kent-order-cage-info"><span><x-table-value :value="$cage->product?->kode" /></span><span aria-hidden="true">·</span><span>{{ $cage->jumlah_dus_awal === null ? $cage->net_kg.' kg' : $cage->jumlah_dus_awal.' dus' }}</span><span aria-hidden="true">·</span><strong class="kent-order-cage-position">{{ \App\Support\LocationCode::html($cage->location?->kode ?? 'Belum ditempatkan') }}</strong></span>
            </div>
            <span class="kent-order-cage-meta"><span @class(['kent-order-cage-status', 'kent-order-cage-status-'.$cage->status->value])>{{ $cage->status->label() }}</span></span>
        </div>
    @empty
        <p class="kent-order-cage-empty">Belum ada cage dalam order ini.</p>
    @endforelse
</div>
