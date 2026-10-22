<x-filament-panels::page>
    <x-laporan-tabs active="inbound" />
    @include('filament.partials.report-context')
    {{ $this->table }}
    <p class="wms-report-note">{{ $this->reportPeriodNote() }} Satu baris mewakili satu Inbound Order. Berat masuk berasal dari histori penerimaan, sehingga tidak berkurang saat stok diambil.</p>
</x-filament-panels::page>
