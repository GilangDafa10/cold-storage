<x-filament-panels::page>
    <x-laporan-tabs active="movement-log" />
    @include('filament.partials.report-context')
    {{ $this->table }}
    <p class="wms-report-note">{{ $this->reportPeriodNote() }} Satu baris mewakili transaksi stok masuk atau keluar yang tercatat. Gunakan filter tanggal, pelanggan, produk, cage, atau tipe.</p>
</x-filament-panels::page>
