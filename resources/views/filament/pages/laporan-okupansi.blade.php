<x-filament-panels::page>
    <x-laporan-tabs active="okupansi" />
    @include('filament.partials.report-context')
    {{ $this->table }}
    <p class="wms-report-note">{{ $this->reportPeriodNote() }} Kapasitas tanpa batas dikecualikan dari persentase okupansi.</p>
</x-filament-panels::page>
