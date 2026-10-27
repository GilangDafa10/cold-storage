@props(['active'])
@if(auth()->user()?->role?->canAccessBackOffice())
<nav data-testid="outbound-tabs" class="kent-module-navigation" aria-label="Navigasi outbound"><x-filament::tabs contained>
    <x-filament::tabs.item tag="a" :href="\App\Filament\Pages\OutboundWork::getUrl()" :active="$active==='work'" :aria-selected="$active==='work' ? 'true' : 'false'" :aria-current="$active==='work' ? 'page' : null" wire:navigate>Kerja</x-filament::tabs.item>
    <x-filament::tabs.item tag="a" :href="\App\Filament\Resources\OutboundOrderResource::getUrl('index')" :active="$active==='data'" :aria-selected="$active==='data' ? 'true' : 'false'" :aria-current="$active==='data' ? 'page' : null" wire:navigate>Data</x-filament::tabs.item>
</x-filament::tabs></nav>
@endif
