@php
    $line = $getRecord();
@endphp
<div class="kent-charge-service">
    <strong>{{ $line->serviceName() }}</strong>
    <p>{{ $line->deskripsi }}</p>
    @if($line->referensi && ! str_contains($line->deskripsi, $line->referensi))
        <span>Ref. {{ $line->referensi }}</span>
    @endif
</div>
