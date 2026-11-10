<x-filament-panels::page class="wms-dashboard">
    <x-laporan-tabs active="grafik" />
    <div class="wms-dashboard-period" role="group" aria-label="Periode grafik">{{ $this->filtersForm }}</div>
    <x-filament-widgets::widgets :columns="['default' => 1, 'lg' => 2]" :widgets="$this->getVisibleWidgets()" :data="['filters' => $this->filters]" />
</x-filament-panels::page>
