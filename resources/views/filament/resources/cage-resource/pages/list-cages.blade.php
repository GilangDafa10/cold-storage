<x-filament-panels::page
    @class([
        'fi-resource-list-records-page',
        'fi-resource-'.str_replace('/', '-', $this->getResource()::getSlug()),
    ])
>
    <div class="flex flex-col gap-y-6">
        @php
            $icons = [
                'PENDING' => 'heroicon-o-clock',
                'STORED' => 'heroicon-o-archive-box',
                'PARTIAL' => 'heroicon-o-cube',
                'PICKED' => 'heroicon-o-check-circle',
                'OUT' => 'heroicon-o-arrow-right-on-rectangle',
            ];
        @endphp
        <section class="wms-cage-summary" role="group" aria-label="Ringkasan dan filter status cage">
            <button type="button" class="wms-cage-stat" data-cage-status="all"
                wire:click="$set('activeTab', 'all')"
                aria-pressed="{{ $this->activeTab === 'all' ? 'true' : 'false' }}">
                <span class="wms-cage-stat-label">Seluruh catatan</span>
                <span class="wms-cage-stat-bottom">
                    <strong data-testid="cage-total">{{ number_format($this->statusSummary['total'], 0, ',', '.') }}</strong>
                    <x-heroicon-o-square-3-stack-3d width="16" height="16" aria-hidden="true" />
                </span>
            </button>
            @foreach (\App\CageStatus::cases() as $status)
                <button type="button" class="wms-cage-stat" data-cage-status="{{ $status->value }}"
                    wire:click="$set('activeTab', '{{ $status->value }}')"
                    aria-pressed="{{ $this->activeTab === $status->value ? 'true' : 'false' }}">
                    <span class="wms-cage-stat-label">{{ $status->label() }}</span>
                    <span class="wms-cage-stat-bottom">
                        <strong data-testid="cage-{{ strtolower($status->value) }}">{{ number_format($this->statusSummary[strtolower($status->value)], 0, ',', '.') }}</strong>
                        <x-dynamic-component :component="$icons[$status->value]" width="16" height="16" aria-hidden="true" />
                    </span>
                </button>
            @endforeach
        </section>

        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE, scopes: $this->getRenderHookScopes()) }}

        {{ $this->table }}

        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER, scopes: $this->getRenderHookScopes()) }}
    </div>
</x-filament-panels::page>
