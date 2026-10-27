<x-filament-panels::page>
    <x-warehouse-tabs active="stock" />
    <p class="wms-operational-data-note">Saldo stok aktif dan reservasi. Cage yang sudah diambil menunggu keluar tidak dihitung sebagai tumpukan pada peta.</p>
    {{ $this->table }}
</x-filament-panels::page>
