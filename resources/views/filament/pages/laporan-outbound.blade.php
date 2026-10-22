<x-filament-panels::page>
    <x-laporan-tabs active="outbound" />
    @include('filament.partials.report-context')
    {{ $this->table }}
    <p class="wms-report-note">{{ $this->reportPeriodNote() }} Satu baris mewakili pengambilan yang sudah dikonfirmasi. Kolom Sudah Keluar Gudang membedakan barang yang telah gate-out.</p>
</x-filament-panels::page>
