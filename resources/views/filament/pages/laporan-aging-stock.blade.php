<x-filament-panels::page>
    <x-laporan-tabs active="aging-stock" />

    @include('filament.partials.report-context', [
        'unit' => 'cage',
        'scope' => 'Umur dihitung sejak tanggal masuk. Penanda kuning mulai 20 hari dan merah mulai 30 hari; angka ini bukan status penagihan.',
    ])

    {{ $this->table }}
</x-filament-panels::page>
