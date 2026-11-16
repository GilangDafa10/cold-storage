@php
    $ageMinutes = $cage->skuCompletionAgeMinutes();
    $hours = intdiv($ageMinutes ?? 0, 60);
    $minutes = ($ageMinutes ?? 0) % 60;
@endphp
<span>
    @if($ageMinutes === null)
        · Waktu penerimaan belum tercatat
    @else
        · Umur penerimaan: {{ $hours ? $hours.' jam'.($minutes ? ' '.$minutes.' menit' : '') : $minutes.' menit' }}
        <time datetime="{{ $cage->created_at->toIso8601String() }}">(diterima {{ $cage->created_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB)</time>
        @if($cage->skuCompletionOverdue())
            <x-filament::badge color="danger" class="inline-flex">Lewat 24 jam</x-filament::badge>
        @endif
    @endif
</span>
