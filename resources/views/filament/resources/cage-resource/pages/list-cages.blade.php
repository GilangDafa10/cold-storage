<x-filament-panels::page
    @class([
        'fi-resource-list-records-page',
        'fi-resource-'.str_replace('/', '-', $this->getResource()::getSlug()),
    ])
>
    <div class="flex flex-col gap-y-6">
        <x-inbound-tabs active="cages" />

        <section class="wms-cage-summary" aria-label="Ringkasan hasil cage">
            <div class="wms-cage-stat wms-cage-stat-total">
                <span>Seluruh catatan</span>
                <strong data-testid="cage-total">{{ number_format($this->statusSummary['total'], 0, ',', '.') }}</strong>
            </div>
            @foreach (\App\CageStatus::cases() as $status)
                <div class="wms-cage-stat">
                    <span>{{ $status->label() }}</span>
                    <strong data-testid="cage-{{ strtolower($status->value) }}">{{ number_format($this->statusSummary[strtolower($status->value)], 0, ',', '.') }}</strong>
                </div>
            @endforeach
        </section>
        <p class="wms-inspection-hint">Ringkasan mengikuti seluruh hasil pencarian dan filter, termasuk halaman tabel lainnya.</p>

        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE, scopes: $this->getRenderHookScopes()) }}

        <x-filament-panels::resources.tabs />

        {{ $this->table }}

        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER, scopes: $this->getRenderHookScopes()) }}
    </div>
</x-filament-panels::page>
