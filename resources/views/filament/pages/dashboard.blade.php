<x-filament-panels::page class="wms-dashboard">
    <div class="wms-dashboard-heading kent-page-heading">
        <div class="kent-page-heading-copy">
            <x-filament::breadcrumbs :breadcrumbs="[filament()->getUrl() => 'Home', 'Gudang Jakarta']" class="kent-page-breadcrumbs" />
            <h1 class="wms-dashboard-title">{{ $this->getHeading() }}</h1>
            <p class="wms-dashboard-subtitle">{{ $this->getSubheading() }}</p>
        </div>
        <div class="kent-dashboard-actions">
            <div class="wms-dashboard-period" role="group" aria-label="Periode dashboard">{{ $this->filtersForm }}</div>
            <div class="kent-dashboard-links">
                @if (\App\Filament\Pages\LaporanStockByLocation::canAccess())
                    <x-filament::button tag="a" color="gray" :href="\App\Filament\Pages\LaporanStockByLocation::getUrl()" icon="heroicon-o-arrow-right" icon-position="after" wire:navigate>Analisis stok</x-filament::button>
                @endif
                @if (\App\Filament\Resources\InboundOrderResource::canCreate())
                    <x-filament::button tag="a" :href="\App\Filament\Resources\InboundOrderResource::getUrl('create')" icon="heroicon-o-plus" wire:navigate>Buat inbound</x-filament::button>
                @endif
            </div>
        </div>
    </div>

    @php
        $visibleWidgets = $this->getVisibleWidgets();
        $widgetData = [
            ...(property_exists($this, 'filters') ? ['filters' => $this->filters] : []),
            ...$this->getWidgetData(),
        ];
    @endphp

    @foreach ($this->getWidgetGroups() as $group => $widgets)
        @php($widgets = array_values(array_intersect($widgets, $visibleWidgets)))

        @if ($group === 'stock')
            <div class="wms-dashboard-bottom-grid">
        @endif

        @if ($widgets)
            <div class="wms-dashboard-section wms-dashboard-{{ $group }}" wire:key="dashboard-section-{{ $group }}">
                @if ($group === 'trends')
                    <h2 class="wms-dashboard-section-title">Analitik operasional</h2>
                @endif

                <x-filament-widgets::widgets
                    :columns="match ($group) {
                        'primary' => $this->getColumns(),
                        'trends' => ['default' => 1, 'md' => 2, 'xl' => 3],
                        default => 1,
                    }"
                    :data="$widgetData"
                    :widgets="$widgets"
                />
            </div>
        @endif

        @if ($group === 'activity')
            </div>
        @endif
    @endforeach
</x-filament-panels::page>
