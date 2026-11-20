<x-filament-panels::page>
    <x-laporan-tabs active="okupansi" />
    <report-read-feedback>
    @include('filament.partials.report-feedback')
    @include('filament.partials.report-context')
    {{ $this->table }}
    <p class="wms-report-note">{{ $this->reportPeriodNote() }} Kapasitas tanpa batas dikecualikan dari persentase okupansi.</p>
    </report-read-feedback>
</x-filament-panels::page>
