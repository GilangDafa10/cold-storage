@props(['active'])

@php
    $role = auth()->user()?->role;
    $canAccessBackOffice = $role?->canAccessBackOffice() ?? false;
    $canScanPutaway = $role?->canScanPutaway() ?? false;
    $tabCount = $canAccessBackOffice ? 2 : ($canScanPutaway ? 1 : 0);
@endphp

<nav data-testid="inbound-tabs" class="wms-inbound-nav kent-module-navigation" aria-label="Navigasi inbound" style="--inbound-tab-count: {{ max(1, $tabCount) }};">
    <x-filament::tabs contained>
        @if ($canAccessBackOffice)
            <x-filament::tabs.item tag="a" :href="\App\Filament\Pages\InboundWork::getUrl()"
                :active="$active === 'work'" :aria-selected="$active === 'work' ? 'true' : 'false'"
                :aria-current="$active === 'work' ? 'page' : null" wire:navigate.hover>Proses</x-filament::tabs.item>
            <x-filament::tabs.item tag="a" :href="\App\Filament\Pages\InboundData::getUrl()"
                :active="$active === 'orders'" :aria-selected="$active === 'orders' ? 'true' : 'false'"
                :aria-current="$active === 'orders' ? 'page' : null" wire:navigate.hover>Daftar Transaksi</x-filament::tabs.item>
        @endif

        @if ($canScanPutaway && ! $canAccessBackOffice)
            <x-filament::tabs.item
                tag="a"
                :href="\App\Filament\Pages\ScanPutaway::getUrl()"
                :active="$active === 'putaway'"
                :aria-selected="$active === 'putaway' ? 'true' : 'false'"
                :aria-current="$active === 'putaway' ? 'page' : null"
                wire:navigate
            >
                <span class="wms-tab-desktop">Konfirmasi Peletakan</span>
                <span class="wms-tab-mobile">Peletakan</span>
            </x-filament::tabs.item>
        @endif

    </x-filament::tabs>
</nav>
