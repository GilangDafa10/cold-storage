@php
    $line = $getRecord();
    $cage = $line->sourceCage();
@endphp
<article class="kent-invoice-charge-card">
    <div class="kent-invoice-charge-heading">
        <h3>{{ $line->deskripsi }}</h3>
        <strong @class(['kent-invoice-charge-negative' => $line->jumlah < 0])>Rp {{ number_format($line->jumlah, 0, ',', '.') }}</strong>
    </div>
    @if($line->manual)<span class="kent-invoice-charge-kind">Baris manual</span>@endif
    <details class="kent-invoice-charge-details"><summary>Rincian perhitungan</summary>
    <dl>
        <div><dt>Cage</dt><dd>@if($cage)<x-filament::link tag="button" type="button" x-on:click.stop="$dispatch('open-record-drawer', { kind: 'cage', id: {{ $cage->id }} })">{{ $cage->cage_id }}</x-filament::link>@else <x-table-empty /> @endif</dd></div>
        <div><dt>Qty</dt><dd>{{ number_format($line->qty, 2, ',', '.') }} {{ $line->satuan }}</dd></div>
        <div><dt>Durasi</dt><dd><x-table-value :value="$line->hari !== null ? number_format($line->hari, 0, ',', '.').' hari' : null" /></dd></div>
        <div><dt>Tarif</dt><dd>Rp {{ number_format($line->tarif, 0, ',', '.') }}</dd></div>
        <div><dt>Periode awal</dt><dd><x-table-value :value="$line->periode_awal?->format('d/m/Y')" /></dd></div>
        <div><dt>Periode akhir</dt><dd><x-table-value :value="$line->periode_akhir?->format('d/m/Y')" /></dd></div>
    </dl>
    </details>
</article>
