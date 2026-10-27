@props(['active'])

@if (auth()->user()?->role?->canScanPutaway())
    <nav data-testid="warehouse-tabs" class="kent-module-navigation" aria-label="Navigasi Warehouse">
        <x-filament::tabs class="kent-module-tabs">
            @if(auth()->user()?->role?->canAccessBackOffice())
                <x-filament::tabs.item tag="a" :href="\App\Filament\Resources\CageResource::getUrl('index')" :active="in_array($active, ['cages', 'stock'])" :aria-selected="in_array($active, ['cages', 'stock']) ? 'true' : 'false'" :aria-current="in_array($active, ['cages', 'stock']) ? 'page' : null" wire:navigate>Daftar Cage</x-filament::tabs.item>
            @endif
            <x-filament::tabs.item
                tag="a"
                :href="\App\Filament\Pages\RoomMap::getUrl()"
                :active="$active === 'map'"
                :aria-selected="$active === 'map' ? 'true' : 'false'"
                :aria-current="$active === 'map' ? 'page' : null"
                wire:navigate
            >
                Peta Kamar
            </x-filament::tabs.item>
            <x-filament::tabs.item
                tag="a"
                :href="\App\Filament\Pages\MoveCage::getUrl()"
                :active="$active === 'move'"
                :aria-selected="$active === 'move' ? 'true' : 'false'"
                :aria-current="$active === 'move' ? 'page' : null"
                wire:navigate
            >
                Pindah Lokasi
            </x-filament::tabs.item>
        </x-filament::tabs>
    </nav>
@endif
