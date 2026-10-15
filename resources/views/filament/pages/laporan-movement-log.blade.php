<x-filament-panels::page>
    <x-laporan-tabs active="movement-log" />

    @include('filament.partials.report-context', [
        'unit' => 'pergerakan',
        'scope' => 'Satu baris mewakili transaksi stok masuk atau keluar yang tercatat. Gunakan filter tanggal, pelanggan, produk, cage, atau tipe.',
    ])

    {{ $this->table }}
</x-filament-panels::page>
