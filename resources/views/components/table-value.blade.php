@props(['value' => null])
@if (in_array(trim((string) $value), ['', '-', '–', '—'], true))
    <x-table-empty />
@else
    {{ $value }}
@endif
