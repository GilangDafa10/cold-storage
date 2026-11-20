<x-filament-panels::page>
    <x-laporan-tabs active="aging-stock" />
    <report-read-feedback>
    @include('filament.partials.report-feedback')
    @include('filament.partials.report-context')
    {{ $this->table }}
    <p class="wms-report-note">{{ $this->reportPeriodNote() }} Umur dihitung sejak tanggal masuk. Penanda kuning mulai 20 hari dan merah mulai 30 hari; angka ini bukan status penagihan.</p>
    </report-read-feedback>
</x-filament-panels::page>
