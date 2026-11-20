{{--
    Review 2 Y13 (2026-09-07): navigasi tab lintas-halaman untuk grup
    "Laporan" — halaman laporan (masing-masing Filament Page + HasTable
    terpisah, TIDAK digabung jadi satu Livewire component raksasa supaya
    kolom/filter/export/query masing-masing yang sudah teruji tidak
    disentuh sama sekali) dihubungkan lewat tab bar ini, disertakan di
    baris paling atas tiap blade halaman. Cuma SATU (LaporanStockByLocation)
    yang terdaftar di sidebar -- lihat komentar di sana & di halaman lain
    (shouldRegisterNavigation() => false).

    Review 2 O7 (2026-09-07): tab ke-7 "Piutang" (LaporanPiutang)
    ditambahkan -- lihat docblock kelasnya.

    $active (string, wajib) diisi tiap blade pemanggil sesuai halamannya
    sendiri, dipakai buat highlight tab yang sedang aktif.
--}}
@props(['active'])

<nav
    class="wms-report-navigation"
    aria-label="Jenis laporan"
    x-data
    x-init="$nextTick(() => {
        const tab = $el.querySelector('[aria-current=page]');
        const list = $el.querySelector('.fi-tabs');
        if (tab && list) list.scrollLeft += tab.getBoundingClientRect().left - list.getBoundingClientRect().left - 12;
    })"
>
    <x-filament::tabs contained class="kent-module-tabs">
        <x-filament::tabs.item tag="a" :href="\App\Filament\Pages\LaporanGrafik::getUrl()" :active="$active === 'grafik'" :aria-current="$active === 'grafik' ? 'page' : null">Overview</x-filament::tabs.item>
        <x-filament::tabs.item
            tag="a"
            :href="\App\Filament\Pages\LaporanStockByLocation::getUrl()"
            :active="$active === 'stock-by-location'"
            :aria-current="$active === 'stock-by-location' ? 'page' : null"
        >
            Stock by Location
        </x-filament::tabs.item>
        <x-filament::tabs.item
            tag="a"
            :href="\App\Filament\Pages\LaporanInbound::getUrl()"
            :active="$active === 'inbound'"
            :aria-current="$active === 'inbound' ? 'page' : null"
        >
            Inbound
        </x-filament::tabs.item>
        <x-filament::tabs.item
            tag="a"
            :href="\App\Filament\Pages\LaporanOutbound::getUrl()"
            :active="$active === 'outbound'"
            :aria-current="$active === 'outbound' ? 'page' : null"
        >
            Outbound
        </x-filament::tabs.item>
        <x-filament::tabs.item
            tag="a"
            :href="\App\Filament\Pages\LaporanAgingStock::getUrl()"
            :active="$active === 'aging-stock'"
            :aria-current="$active === 'aging-stock' ? 'page' : null"
        >
            Aging Stock
        </x-filament::tabs.item>
        <x-filament::tabs.item
            tag="a"
            :href="\App\Filament\Pages\LaporanOkupansi::getUrl()"
            :active="$active === 'okupansi'"
            :aria-current="$active === 'okupansi' ? 'page' : null"
        >
            Okupansi
        </x-filament::tabs.item>
        <x-filament::tabs.item
            tag="a"
            :href="\App\Filament\Pages\LaporanMovementLog::getUrl()"
            :active="$active === 'movement-log'"
            :aria-current="$active === 'movement-log' ? 'page' : null"
        >
            Movement Log
        </x-filament::tabs.item>
        <x-filament::tabs.item
            tag="a"
            :href="\App\Filament\Pages\LaporanPiutang::getUrl()"
            :active="$active === 'piutang'"
            :aria-current="$active === 'piutang' ? 'page' : null"
        >
            Piutang
        </x-filament::tabs.item>
    </x-filament::tabs>
    <span wire:ignore class="wms-report-updated" data-report-updated>Diperbarui {{ now()->format('H:i:s') }} WIB</span>
</nav>
