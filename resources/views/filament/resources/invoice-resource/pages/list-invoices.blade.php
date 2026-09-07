{{--
    Review 2 Y13 (2026-09-07): view kustom (default-nya pakai blade
    vendor Filament tanpa tab) -- ditambah <x-invoicing-tabs> di atas
    tabel, sisanya replika struktur vendor
    (filament/filament/resources/views/resources/pages/list-records.blade.php)
    supaya render hook & class wrapper resource tetap sama, cuma
    disisipi tab bar.
--}}
<x-filament-panels::page
    @class([
        'fi-resource-list-records-page',
        'fi-resource-'.str_replace('/', '-', $this->getResource()::getSlug()),
    ])
>
    <div class="flex flex-col gap-y-6">
        <x-invoicing-tabs active="invoice" />

        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE, scopes: $this->getRenderHookScopes()) }}

        {{ $this->table }}

        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER, scopes: $this->getRenderHookScopes()) }}
    </div>
</x-filament-panels::page>
