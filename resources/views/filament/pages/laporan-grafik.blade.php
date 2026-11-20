<x-filament-panels::page class="wms-dashboard wms-report-overview">
    <x-laporan-tabs active="grafik" />
    <report-read-feedback>
    @include('filament.partials.report-feedback')
    @php($visibleWidgets = $this->getVisibleWidgets())
    @foreach ($this->getWidgetGroups() as $group => $widgets)
        @php($widgets = array_values(array_intersect($widgets, $visibleWidgets)))
        @if ($widgets)
            <div class="wms-overview-{{ $group }}" wire:key="overview-{{ $group }}">
                <x-filament-widgets::widgets
                    :columns="$group === 'summary' ? 1 : ['default' => 1, 'lg' => 2]"
                    :widgets="$widgets"
                    :data="['filters' => $this->filters]"
                />
            </div>
        @endif
    @endforeach
    </report-read-feedback>
</x-filament-panels::page>
