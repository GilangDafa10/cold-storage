{{--
    Review 2 Y13 (2026-09-07): navigasi tab lintas-halaman untuk grup
    "Invoicing" -- InvoiceResource (Daftar Invoice) & LaporanJatuhTempoPeriode
    (Jatuh Tempo Periode) digabung jadi satu menu sidebar "Invoice" lewat
    tab bar ini, pola sama persis dengan `laporan-tabs.blade.php`.
    LaporanJatuhTempoPeriode: shouldRegisterNavigation() => false.

    $active (string, wajib): 'invoice' | 'jatuh-tempo-periode'.
--}}
@props(['active'])

<nav class="wms-invoice-navigation" aria-label="Menu invoice">
<x-filament::tabs contained class="kent-module-tabs">
    <x-filament::tabs.item
        tag="a"
        :href="\App\Filament\Resources\InvoiceResource::getUrl('index')"
        :active="$active === 'invoice'"
    >
        Daftar Invoice
    </x-filament::tabs.item>
    <x-filament::tabs.item
        tag="a"
        :href="\App\Filament\Pages\LaporanJatuhTempoPeriode::getUrl()"
        :active="$active === 'jatuh-tempo-periode'"
    >
        Pratinjau Tagihan
    </x-filament::tabs.item>
    <x-filament::tabs.item tag="a" :href="\App\Filament\Pages\RincianTagihan::getUrl()" :active="$active === 'rincian-tagihan'">Rincian Tagihan</x-filament::tabs.item>
</x-filament::tabs>
    <span wire:ignore class="wms-invoice-updated" data-invoice-updated>Diperbarui {{ now('Asia/Jakarta')->format('H:i:s') }} WIB</span>
</nav>
