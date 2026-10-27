<x-filament-panels::page>
    <x-inbound-tabs active="orders" />
    <p class="wms-operational-data-note">Satu baris per siklus cage. Order tanpa cage tetap tercatat. Berat masuk mengikuti riwayat penerimaan.</p>
    {{ $this->table }}
</x-filament-panels::page>
