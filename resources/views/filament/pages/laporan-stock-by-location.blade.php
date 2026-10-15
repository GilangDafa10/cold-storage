<x-filament-panels::page>
    <x-laporan-tabs active="stock-by-location" />

    @include('filament.partials.report-context', [
        'unit' => 'cage',
        'scope' => 'Cage berstatus Stored, Partial, atau Picked. Cage yang menunggu putaway atau sudah keluar tidak disertakan.',
    ])

    {{ $this->table }}
</x-filament-panels::page>
