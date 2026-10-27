<x-filament-panels::page class="fi-resource-list-records-page kent-outbound-orders">
    <div class="flex flex-col gap-y-6">
        <x-outbound-tabs active="data" />
        <x-filament-panels::resources.tabs />
        {{ $this->table }}
    </div>
</x-filament-panels::page>
