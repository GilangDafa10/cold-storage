<x-filament-panels::page class="wms-dashboard">
    <div class="wms-dashboard-heading kent-page-heading">
        <div class="kent-page-heading-copy">
            <x-filament::breadcrumbs :breadcrumbs="[filament()->getUrl() => 'Home', 'Gudang Jakarta']" class="kent-page-breadcrumbs" />
            <h1 class="wms-dashboard-title">{{ $this->getHeading() }}</h1>
            <p class="wms-dashboard-subtitle">{{ $this->getSubheading() }}</p>
        </div>
        <div class="kent-dashboard-actions">
            <x-filament::button tag="a" :href="\App\Filament\Pages\LaporanGrafik::getUrl()" color="gray" icon="heroicon-o-chart-bar" wire:navigate>Lihat grafik</x-filament::button>
            <div class="kent-dashboard-links">
                @if (\App\Filament\Resources\InboundOrderResource::canCreate())
                    <x-filament::button tag="a" :href="\App\Filament\Pages\InboundWork::getUrl()" icon="heroicon-o-plus" wire:navigate>Buat inbound</x-filament::button>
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

    <div class="wms-dashboard-grid">
    @foreach ($this->getWidgetGroups() as $group => $widgets)
        @php($widgets = array_values(array_intersect($widgets, $visibleWidgets)))

        @if ($widgets)
            <div @if($group === 'alerts') id="home-warnings" @endif class="wms-dashboard-section wms-dashboard-{{ $group }}" wire:key="dashboard-section-{{ $group }}">
                <x-filament-widgets::widgets
                    :columns="$group === 'inventory' ? ['default' => 1, 'md' => 2, 'xl' => 3] : ($group === 'operations' ? $this->getColumns() : 1)"
                    :data="$widgetData"
                    :widgets="$widgets"
                />
            </div>
        @endif
    @endforeach
    </div>
</x-filament-panels::page>
