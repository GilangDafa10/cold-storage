@php
    $summary = $this->getOccupancySummary();
@endphp

<x-filament-panels::page>
    {{-- Ringkasan cuma menghitung lokasi aktif (lihat komentar
         LaporanOkupansi::getOccupancySummary()) --}}
    <div class="grid grid-cols-2 gap-4 md:grid-cols-5">
        <x-filament::section>
            <div class="text-sm text-gray-500 dark:text-gray-400">Total Lokasi Aktif</div>
            <div class="text-2xl font-bold">{{ $summary['total'] }}</div>
        </x-filament::section>
        <x-filament::section>
            <div class="text-sm text-gray-500 dark:text-gray-400">Kosong</div>
            <div class="text-2xl font-bold text-success-600 dark:text-success-400">{{ $summary['kosong'] }}</div>
        </x-filament::section>
        <x-filament::section>
            <div class="text-sm text-gray-500 dark:text-gray-400">Terisi Sebagian</div>
            <div class="text-2xl font-bold text-warning-600 dark:text-warning-400">{{ $summary['sebagian'] }}</div>
        </x-filament::section>
        <x-filament::section>
            <div class="text-sm text-gray-500 dark:text-gray-400">Penuh</div>
            <div class="text-2xl font-bold text-danger-600 dark:text-danger-400">{{ $summary['penuh'] }}</div>
        </x-filament::section>
        <x-filament::section>
            <div class="text-sm text-gray-500 dark:text-gray-400">Okupansi Keseluruhan</div>
            <div class="text-2xl font-bold">{{ $summary['persen'] }}%</div>
        </x-filament::section>
    </div>

    {{ $this->table }}
</x-filament-panels::page>
