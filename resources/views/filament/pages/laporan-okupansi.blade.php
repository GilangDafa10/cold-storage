@php
    $summary = $this->getOccupancySummary();
@endphp

<x-filament-panels::page>
    <x-laporan-tabs active="okupansi" />

    @include('filament.partials.report-context', [
        'unit' => 'lokasi',
        'scope' => 'Tabel mengikuti filter. Ringkasan keseluruhan di bawah mencakup seluruh lokasi aktif, tanpa mengikuti filter tabel.',
    ])

    <div class="wms-report-section-heading">
        <h2>Ringkasan seluruh lokasi aktif</h2>
        <p>Tidak mengikuti pencarian atau filter tabel. Lokasi yang tidak dapat digunakan dikecualikan.</p>
    </div>
    <div class="wms-report-summary">
        <x-filament::section>
            <div class="text-sm text-gray-500">Total Lokasi Aktif</div>
            <div class="text-2xl font-bold">{{ $summary['total'] }}</div>
        </x-filament::section>
        <x-filament::section>
            <div class="text-sm text-gray-500">Kosong</div>
            <div class="text-2xl font-bold" style="color: rgb(var(--success-600));">{{ $summary['kosong'] }}</div>
        </x-filament::section>
        <x-filament::section>
            <div class="text-sm text-gray-500">Terisi Sebagian</div>
            <div class="text-2xl font-bold" style="color: rgb(var(--warning-600));">{{ $summary['sebagian'] }}</div>
        </x-filament::section>
        <x-filament::section>
            <div class="text-sm text-gray-500">Penuh</div>
            <div class="text-2xl font-bold" style="color: rgb(var(--danger-600));">{{ $summary['penuh'] }}</div>
        </x-filament::section>
        <x-filament::section>
            <div class="text-sm text-gray-500">Okupansi Keseluruhan</div>
            <div class="text-2xl font-bold">{{ $summary['persen'] }}%</div>
        </x-filament::section>
    </div>

    {{ $this->table }}
</x-filament-panels::page>
