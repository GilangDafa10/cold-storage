@php
    $line = $getRecord();
    $service = $line->pricingType?->nama ?? match ($line->jenis_baris) {
        'inbound' => 'Inbound',
        'outbound' => 'Outbound',
        'plug_in' => 'Plug In',
        'overtime' => 'Overtime',
        'sewa_bulan_penuh', 'sewa_sisa_hari' => 'Penyimpanan bulanan',
        'sewa_harian', 'sewa_harian_sisa' => 'Penyimpanan harian',
        default => $line->manual ? 'Layanan manual' : 'Layanan',
    };
@endphp
<div class="kent-charge-service">
    <strong>{{ $service }}</strong>
    <p>{{ $line->deskripsi }}</p>
    @if($line->referensi && ! str_contains($line->deskripsi, $line->referensi))
        <span>Ref. {{ $line->referensi }}</span>
    @endif
</div>
