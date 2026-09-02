<x-filament-panels::page>
    <div class="space-y-6">
        {{-- UI redesign Fase 3 (2026-09-02): 5 kartu angka dulu di sini,
             sekarang PutawayOverviewStatsWidget + OccupancyChartWidget
             (doughnut Kosong/Sebagian/Penuh) -- lihat catatan di
             PutawayOverview.php::getHeaderWidgets(). --}}

        @if ($oldestPendingCages->isNotEmpty())
            <div class="wms-animate-in rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                <p class="mb-3 font-medium">Cage Menunggu Putaway Terlama</p>
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 dark:border-gray-700">
                            <th class="py-2 text-left font-medium text-gray-500 dark:text-gray-400">Cage ID</th>
                            <th class="py-2 text-left font-medium text-gray-500 dark:text-gray-400">Pelanggan</th>
                            <th class="py-2 text-left font-medium text-gray-500 dark:text-gray-400">SKU</th>
                            <th class="py-2 text-left font-medium text-gray-500 dark:text-gray-400">Tgl Masuk</th>
                            <th class="py-2 text-right font-medium text-gray-500 dark:text-gray-400">Umur</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                        @foreach ($oldestPendingCages as $cage)
                            <tr>
                                <td class="py-2 font-mono">{{ $cage->cage_id }}</td>
                                <td class="py-2">{{ $cage->customer->nama }}</td>
                                <td class="py-2">{{ $cage->product->kode }}</td>
                                <td class="py-2">{{ $cage->tgl_masuk->format('d/m/Y') }}</td>
                                <td class="py-2 text-right">{{ $cage->tgl_masuk->diffInDays(now()) }} hari</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
            <a href="{{ \filament()->getUrl() }}/scan-putaway" class="wms-animate-in flex items-center justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 hover:ring-primary-500 transition dark:bg-gray-800 dark:ring-gray-700">
                <span class="flex items-center gap-3 font-medium">
                    <x-heroicon-o-qr-code class="h-5 w-5 text-primary-600" />
                    Scan Putaway
                </span>
                <x-heroicon-o-chevron-right class="h-5 w-5 text-gray-400" />
            </a>
            <a href="{{ \filament()->getUrl() }}/occupancy-report" class="wms-animate-in flex items-center justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 hover:ring-primary-500 transition dark:bg-gray-800 dark:ring-gray-700">
                <span class="flex items-center gap-3 font-medium">
                    <x-heroicon-o-chart-pie class="h-5 w-5 text-primary-600" />
                    Laporan Okupansi
                </span>
                <x-heroicon-o-chevron-right class="h-5 w-5 text-gray-400" />
            </a>
        </div>
    </div>
</x-filament-panels::page>
