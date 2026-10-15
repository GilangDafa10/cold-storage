<x-filament-panels::page class="wms-dashboard">
    <div class="wms-dashboard-heading">
        <div>
            <h1 class="wms-dashboard-title">{{ $this->getHeading() }}</h1>
            <p class="wms-dashboard-subtitle">{{ $this->getSubheading() }}</p>
        </div>
        <div class="wms-dashboard-period" role="group" aria-label="Periode dashboard">
            {{ $this->filtersForm }}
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

        @if ($widgets)
            <div class="wms-dashboard-section wms-dashboard-{{ $group }}" wire:key="dashboard-section-{{ $group }}">
                @if ($group === 'trends')
                    <h2 class="wms-dashboard-section-title">Analitik operasional</h2>
                @endif

                <x-filament-widgets::widgets
                    :columns="match ($group) {
                        'primary' => $this->getColumns(),
                        'trends' => ['default' => 1, 'md' => 2],
                        default => 1,
                    }"
                    :data="$widgetData"
                    :widgets="$widgets"
                />
            </div>
        @endif
    @endforeach
</x-filament-panels::page>
