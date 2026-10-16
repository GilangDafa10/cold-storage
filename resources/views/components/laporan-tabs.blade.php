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

<x-filament::tabs contained class="mb-4 kent-module-tabs">
    <x-filament::tabs.item
        tag="a"
        :href="\App\Filament\Pages\LaporanStockByLocation::getUrl()"
        :active="$active === 'stock-by-location'"
    >
        Stock by Location
    </x-filament::tabs.item>
    <x-filament::tabs.item
        tag="a"
        :href="\App\Filament\Pages\LaporanInbound::getUrl()"
        :active="$active === 'inbound'"
    >
        Inbound
    </x-filament::tabs.item>
    <x-filament::tabs.item
        tag="a"
        :href="\App\Filament\Pages\LaporanOutbound::getUrl()"
        :active="$active === 'outbound'"
    >
        Outbound
    </x-filament::tabs.item>
    <x-filament::tabs.item
        tag="a"
        :href="\App\Filament\Pages\LaporanAgingStock::getUrl()"
        :active="$active === 'aging-stock'"
    >
        Aging Stock
    </x-filament::tabs.item>
    <x-filament::tabs.item
        tag="a"
        :href="\App\Filament\Pages\LaporanOkupansi::getUrl()"
        :active="$active === 'okupansi'"
    >
        Okupansi
    </x-filament::tabs.item>
    <x-filament::tabs.item
        tag="a"
        :href="\App\Filament\Pages\LaporanMovementLog::getUrl()"
        :active="$active === 'movement-log'"
    >
        Movement Log
    </x-filament::tabs.item>
    <x-filament::tabs.item
        tag="a"
        :href="\App\Filament\Pages\LaporanPiutang::getUrl()"
        :active="$active === 'piutang'"
    >
        Piutang
    </x-filament::tabs.item>
</x-filament::tabs>
