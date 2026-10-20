@props(['active'])

@php
    $role = auth()->user()?->role;
    $canAccessBackOffice = $role?->canAccessBackOffice() ?? false;
    $canScanPutaway = $role?->canScanPutaway() ?? false;
    $tabCount = ($canAccessBackOffice ? 2 : 0) + ($canScanPutaway ? 3 : 0);
@endphp

<nav data-testid="inbound-tabs" class="wms-inbound-nav kent-module-navigation {{ in_array($active, ['map', 'move']) ? 'wms-inbound-nav-wide' : '' }}" aria-label="Navigasi inbound" style="--inbound-tab-count: {{ max(1, $tabCount) }};">
    <x-filament::tabs contained>
        @if ($canAccessBackOffice)
            <x-filament::tabs.item
                tag="a"
                :href="\App\Filament\Resources\InboundOrderResource::getUrl('index')"
                :active="$active === 'orders'"
                :aria-selected="$active === 'orders' ? 'true' : 'false'"
                :aria-current="$active === 'orders' ? 'page' : null"
                wire:navigate
            >
                <span class="wms-tab-desktop">Inbound Order &amp; Penimbangan</span>
                <span class="wms-tab-mobile">Order &amp; Timbang</span>
            </x-filament::tabs.item>
        @endif

        @if ($canScanPutaway)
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

        @if ($canAccessBackOffice)
            <x-filament::tabs.item
                tag="a"
                :href="\App\Filament\Resources\CageResource::getUrl('index')"
                :active="$active === 'cages'"
                :aria-selected="$active === 'cages' ? 'true' : 'false'"
                :aria-current="$active === 'cages' ? 'page' : null"
                wire:navigate
            >
                Daftar Cage
            </x-filament::tabs.item>
        @endif
        @if($canScanPutaway)
            <x-filament::tabs.item tag="a" :href="\App\Filament\Pages\RoomMap::getUrl()" :active="$active === 'map'" :aria-selected="$active === 'map' ? 'true' : 'false'" :aria-current="$active === 'map' ? 'page' : null" wire:navigate>Peta Kamar</x-filament::tabs.item>
            <x-filament::tabs.item tag="a" :href="\App\Filament\Pages\MoveCage::getUrl()" :active="$active === 'move'" :aria-selected="$active === 'move' ? 'true' : 'false'" :aria-current="$active === 'move' ? 'page' : null" wire:navigate>Pindah Lokasi</x-filament::tabs.item>
        @endif
    </x-filament::tabs>
</nav>
