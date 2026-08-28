<x-filament-panels::page>
    <div class="space-y-6">
        <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
            <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                <div class="flex items-center gap-4">
                    <div class="rounded-lg bg-amber-50 p-3 text-amber-600 dark:bg-amber-900/30">
                        <x-heroicon-o-clock class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Cage Menunggu Putaway</p>
                        <p class="text-3xl font-bold">{{ $this->cagesPendingPutaway }}</p>
                    </div>
                </div>
            </div>

            <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                <div class="flex items-center gap-4">
                    <div class="rounded-lg bg-green-50 p-3 text-green-600 dark:bg-green-900/30">
                        <x-heroicon-o-check-circle class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Cage Sudah STORED</p>
                        <p class="text-3xl font-bold">{{ $this->cagesStored }}</p>
                    </div>
                </div>
            </div>

            <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                <div class="flex items-center gap-4">
                    <div class="rounded-lg bg-blue-50 p-3 text-blue-600 dark:bg-blue-900/30">
                        <x-heroicon-o-chart-pie class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Okupansi</p>
                        <p class="text-3xl font-bold">{{ $this->occupancyPercentage }}%</p>
                    </div>
                </div>
            </div>

            <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                <div class="flex items-center gap-4">
                    <div class="rounded-lg bg-emerald-50 p-3 text-emerald-600 dark:bg-emerald-900/30">
                        <x-heroicon-o-map-pin class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Lokasi Kosong</p>
                        <p class="text-3xl font-bold">{{ $this->emptyLocations }}</p>
                    </div>
                </div>
            </div>

            <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                <div class="flex items-center gap-4">
                    <div class="rounded-lg bg-red-50 p-3 text-red-600 dark:bg-red-900/30">
                        <x-heroicon-o-x-circle class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Lokasi Penuh</p>
                        <p class="text-3xl font-bold">{{ $this->fullLocations }}</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
            <a href="{{ \filament()->getUrl() }}/scan-putaway" class="flex items-center justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 hover:ring-primary-500 transition dark:bg-gray-800 dark:ring-gray-700">
                <span class="flex items-center gap-3 font-medium">
                    <x-heroicon-o-qr-code class="h-5 w-5 text-primary-600" />
                    Scan Putaway
                </span>
                <x-heroicon-o-chevron-right class="h-5 w-5 text-gray-400" />
            </a>
            <a href="{{ \filament()->getUrl() }}/laporan-okupansi" class="flex items-center justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 hover:ring-primary-500 transition dark:bg-gray-800 dark:ring-gray-700">
                <span class="flex items-center gap-3 font-medium">
                    <x-heroicon-o-chart-pie class="h-5 w-5 text-primary-600" />
                    Laporan Okupansi
                </span>
                <x-heroicon-o-chevron-right class="h-5 w-5 text-gray-400" />
            </a>
        </div>
    </div>
</x-filament-panels::page>
