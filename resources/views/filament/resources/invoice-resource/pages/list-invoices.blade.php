<x-filament-panels::page
    @class([
        'fi-resource-list-records-page',
        'fi-resource-'.str_replace('/', '-', $this->getResource()::getSlug()),
    ])
>
    <invoice-read-feedback>
    @include('filament.partials.invoice-feedback')
    <div class="wms-invoice-stack">
        <x-invoicing-tabs active="invoice" />
        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE, scopes: $this->getRenderHookScopes()) }}
        <x-filament-panels::resources.tabs />

        <div class="kent-invoice-table">{{ $this->table }}</div>
        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER, scopes: $this->getRenderHookScopes()) }}
    </div>
    </invoice-read-feedback>
</x-filament-panels::page>
