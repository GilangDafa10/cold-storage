<x-filament-panels::page>
    <div class="space-y-6">
        <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
            <div class="wms-animate-in rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                <div class="flex items-center gap-4">
                    <div class="rounded-lg bg-blue-50 p-3 text-blue-600 dark:bg-blue-900/30">
                        <x-heroicon-o-cube class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Total Cage Tersimpan</p>
                        <p class="text-3xl font-bold">{{ $this->cageTersimpan }}</p>
                    </div>
                </div>
            </div>

            <div class="wms-animate-in rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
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

            <div class="wms-animate-in rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                <div class="flex items-center gap-4">
                    <div class="rounded-lg bg-amber-50 p-3 text-amber-600 dark:bg-amber-900/30">
                        <x-heroicon-o-exclamation-triangle class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Stock Mendekati Expiry</p>
                        <p class="text-3xl font-bold">{{ $this->nearExpiry }}</p>
                    </div>
                </div>
            </div>

            <div class="wms-animate-in rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                <div class="flex items-center gap-4">
                    <div class="rounded-lg bg-green-50 p-3 text-green-600 dark:bg-green-900/30">
                        <x-heroicon-o-arrow-down-tray class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Inbound Bulan Ini</p>
                        <p class="text-3xl font-bold">{{ $this->inboundThisMonth }}</p>
                    </div>
                </div>
            </div>

            <div class="wms-animate-in rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                <div class="flex items-center gap-4">
                    <div class="rounded-lg bg-purple-50 p-3 text-purple-600 dark:bg-purple-900/30">
                        <x-heroicon-o-arrow-up-tray class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Outbound Bulan Ini</p>
                        <p class="text-3xl font-bold">{{ $this->outboundThisMonth }}</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
            <a href="{{ \filament()->getUrl() }}/stock-by-location-report" class="wms-animate-in flex items-center justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 hover:ring-primary-500 transition dark:bg-gray-800 dark:ring-gray-700">
                <span class="flex items-center gap-3 font-medium">
                    <x-heroicon-o-map-pin class="h-5 w-5 text-primary-600" />
                    Stock by Location
                </span>
                <x-heroicon-o-chevron-right class="h-5 w-5 text-gray-400" />
            </a>
            <a href="{{ \filament()->getUrl() }}/aging-stock-report" class="wms-animate-in flex items-center justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 hover:ring-primary-500 transition dark:bg-gray-800 dark:ring-gray-700">
                <span class="flex items-center gap-3 font-medium">
                    <x-heroicon-o-clock class="h-5 w-5 text-primary-600" />
                    Aging Stock
                </span>
                <x-heroicon-o-chevron-right class="h-5 w-5 text-gray-400" />
            </a>
            <a href="{{ \filament()->getUrl() }}/occupancy-report" class="wms-animate-in flex items-center justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 hover:ring-primary-500 transition dark:bg-gray-800 dark:ring-gray-700">
                <span class="flex items-center gap-3 font-medium">
                    <x-heroicon-o-chart-pie class="h-5 w-5 text-primary-600" />
                    Okupansi
                </span>
                <x-heroicon-o-chevron-right class="h-5 w-5 text-gray-400" />
            </a>
            <a href="{{ \filament()->getUrl() }}/inbound-report" class="wms-animate-in flex items-center justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 hover:ring-primary-500 transition dark:bg-gray-800 dark:ring-gray-700">
                <span class="flex items-center gap-3 font-medium">
                    <x-heroicon-o-arrow-down-tray class="h-5 w-5 text-primary-600" />
                    Laporan Inbound
                </span>
                <x-heroicon-o-chevron-right class="h-5 w-5 text-gray-400" />
            </a>
            <a href="{{ \filament()->getUrl() }}/outbound-report" class="wms-animate-in flex items-center justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 hover:ring-primary-500 transition dark:bg-gray-800 dark:ring-gray-700">
                <span class="flex items-center gap-3 font-medium">
                    <x-heroicon-o-arrow-up-tray class="h-5 w-5 text-primary-600" />
                    Laporan Outbound
                </span>
                <x-heroicon-o-chevron-right class="h-5 w-5 text-gray-400" />
            </a>
            <a href="{{ \filament()->getUrl() }}/movement-log" class="wms-animate-in flex items-center justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 hover:ring-primary-500 transition dark:bg-gray-800 dark:ring-gray-700">
                <span class="flex items-center gap-3 font-medium">
                    <x-heroicon-o-arrows-right-left class="h-5 w-5 text-primary-600" />
                    Movement Log
                </span>
                <x-heroicon-o-chevron-right class="h-5 w-5 text-gray-400" />
            </a>
        </div>
    </div>
</x-filament-panels::page>
