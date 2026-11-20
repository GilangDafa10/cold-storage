<x-filament-panels::page>
    <x-laporan-tabs active="stock-by-location" />
    <report-read-feedback>
    @include('filament.partials.report-feedback')
    @include('filament.partials.report-context')
    {{ $this->table }}
    <p class="wms-report-note">{{ $this->reportPeriodNote() }} Bebas reservasi = saldo fisik dikurangi pick pending; syarat dasar auto-pick juga mempertimbangkan kondisi dan kedaluwarsa. Urutan FIFO dan akses tumpukan tetap berlaku.</p>
    </report-read-feedback>
</x-filament-panels::page>
