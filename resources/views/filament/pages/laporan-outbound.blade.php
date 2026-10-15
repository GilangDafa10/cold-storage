<x-filament-panels::page>
    <x-laporan-tabs active="outbound" />

    @include('filament.partials.report-context', [
        'unit' => 'pengambilan',
        'scope' => 'Satu baris mewakili pengambilan yang sudah dikonfirmasi. Kolom Sudah Keluar Gudang membedakan barang yang telah gate-out.',
    ])

    {{ $this->table }}
</x-filament-panels::page>
