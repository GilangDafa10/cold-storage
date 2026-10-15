<x-filament-panels::page>
    <x-laporan-tabs active="inbound" />

    @include('filament.partials.report-context', [
        'unit' => 'order',
        'scope' => 'Satu baris mewakili satu Inbound Order. Berat masuk berasal dari histori penerimaan, sehingga tidak berkurang saat stok diambil.',
    ])

    {{ $this->table }}
</x-filament-panels::page>
