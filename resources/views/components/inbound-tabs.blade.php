@props(['active'])

@php
    $role = auth()->user()?->role;
    $canAccessBackOffice = $role?->canAccessBackOffice() ?? false;
    $canScanPutaway = $role?->canScanPutaway() ?? false;
@endphp

<div data-testid="inbound-tabs" style="overflow-x: auto; padding-bottom: 0.25rem;">
    <x-filament::tabs contained>
        @if ($canAccessBackOffice)
            <x-filament::tabs.item
                tag="a"
                :href="\App\Filament\Resources\InboundOrderResource::getUrl('index')"
                :active="$active === 'orders'"
                wire:navigate
            >
                Inbound Order &amp; Penimbangan
            </x-filament::tabs.item>
        @endif

        @if ($canScanPutaway)
            <x-filament::tabs.item
                tag="a"
                :href="\App\Filament\Pages\ScanPutaway::getUrl()"
                :active="$active === 'putaway'"
                wire:navigate
            >
                Konfirmasi Peletakan
            </x-filament::tabs.item>
        @endif

        @if ($canAccessBackOffice)
            <x-filament::tabs.item
                tag="a"
                :href="\App\Filament\Resources\CageResource::getUrl('index')"
                :active="$active === 'cages'"
                wire:navigate
            >
                Daftar Cage
            </x-filament::tabs.item>
        @endif
    </x-filament::tabs>
</div>
