{{-- Operational information only: keep customer/order identities out of the driver's queue. --}}
<div class="wms-outbound-mobile">
    @foreach ($queue as $p)
        <article class="wms-outbound-queue-card" wire:key="queue-mobile-{{ $p->id }}">
            <div class="wms-outbound-heading"><strong class="wms-outbound-cage">{{ $p->cage->cage_id }}</strong><x-filament::badge color="warning">{{ $p->dus_rencana }} dus</x-filament::badge></div>
            <dl>
                <div><dt>SKU</dt><dd>{{ $p->cage->product->kode }}</dd></div>
                <div><dt>Lokasi</dt><dd>{{ $p->cage->location?->kode ?? '—' }}</dd></div>
            </dl>
            @include('filament.partials.cage-expiry', ['cage' => $p->cage])
        </article>
    @endforeach
</div>
<div class="wms-outbound-desktop wms-workspace-scroll">
    <x-table-row-details>
<table class="wms-workspace-table">
        <caption class="sr-only">Cage yang menunggu pengambilan</caption>
        <thead><tr><th scope="col">Cage ID</th><th scope="col">SKU</th><th scope="col">Lokasi</th><th scope="col">Dus Rencana</th><th scope="col">Expiry dan Kondisi</th></tr></thead>
        <tbody>
            @foreach ($queue as $p)
                <tr tabindex="0" data-detail-row="true" aria-label="Lihat detail baris" wire:key="queue-desktop-{{ $p->id }}">
                    <td class="wms-operational-code">{{ $p->cage->cage_id }}</td><td>{{ $p->cage->product->kode }}</td><td>{{ $p->cage->location?->kode ?? '—' }}</td><td class="wms-number">{{ $p->dus_rencana }}</td>
                    <td>@include('filament.partials.cage-expiry', ['cage' => $p->cage])</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</x-table-row-details>
</div>
