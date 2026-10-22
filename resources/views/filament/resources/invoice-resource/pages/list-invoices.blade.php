<x-filament-panels::page
    @class([
        'fi-resource-list-records-page',
        'fi-resource-'.str_replace('/', '-', $this->getResource()::getSlug()),
    ])
>
    <div class="wms-invoice-stack">
        <x-invoicing-tabs active="invoice" />
        @php($summary = $this->statusSummary)
        <div>
            <dl class="wms-invoice-stats" aria-label="Jumlah seluruh invoice sesuai filter dan pencarian">
                <div class="wms-invoice-stat"><dt>Invoice sesuai pilihan</dt><dd>{{ $summary['total'] }}</dd></div>
                <div class="wms-invoice-stat"><dt>Draft</dt><dd>{{ $summary['draft'] }}</dd></div>
                <div class="wms-invoice-stat"><dt>Terbit</dt><dd>{{ $summary['terbit'] }}</dd></div>
                <div class="wms-invoice-stat"><dt>Lunas</dt><dd>{{ $summary['lunas'] }}</dd></div>
            </dl>
            <p class="wms-invoice-note">Ringkasan mengikuti filter dan pencarian, mencakup seluruh hasil pada semua halaman tabel.</p>
        </div>
        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE, scopes: $this->getRenderHookScopes()) }}
        <x-filament-panels::resources.tabs />

        {{ $this->table }}
        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER, scopes: $this->getRenderHookScopes()) }}
    </div>
</x-filament-panels::page>
