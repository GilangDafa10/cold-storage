<x-filament-panels::page>
    <x-outbound-tabs active="data" />
    <p class="wms-operational-data-note">Satu baris per SKU/pengambilan. Permintaan SKU dapat berulang pada beberapa tugas dalam order yang sama.</p>
    {{ $this->table }}
</x-filament-panels::page>
