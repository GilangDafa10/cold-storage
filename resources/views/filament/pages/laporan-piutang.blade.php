<x-filament-panels::page>
    <x-laporan-tabs active="piutang" />
    @include('filament.partials.report-context')
    {{ $this->table }}
    <p class="wms-report-note">{{ $this->reportPeriodNote() }} Hanya invoice berstatus Terbit yang disertakan. Draft dan Lunas tidak masuk piutang; umur mengikuti tanggal jatuh tempo invoice.</p>
</x-filament-panels::page>
