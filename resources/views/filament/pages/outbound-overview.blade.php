<x-filament-panels::page>
    <div class="space-y-6">
        <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
            <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                <div class="flex items-center gap-4">
                    <div class="rounded-lg bg-blue-50 p-3 text-blue-600 dark:bg-blue-900/30">
                        <x-heroicon-o-clipboard-document-list class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Outbound Order Hari Ini</p>
                        <p class="text-3xl font-bold">{{ $this->outboundOrdersToday }}</p>
                    </div>
                </div>
            </div>

            <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                <div class="flex items-center gap-4">
                    <div class="rounded-lg bg-amber-50 p-3 text-amber-600 dark:bg-amber-900/30">
                        <x-heroicon-o-clock class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Pick Menunggu</p>
                        <p class="text-3xl font-bold">{{ $this->picksPending }}</p>
                    </div>
                </div>
            </div>

            <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                <div class="flex items-center gap-4">
                    <div class="rounded-lg bg-green-50 p-3 text-green-600 dark:bg-green-900/30">
                        <x-heroicon-o-check-circle class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Pick Selesai</p>
                        <p class="text-3xl font-bold">{{ $this->picksCompleted }}</p>
                    </div>
                </div>
            </div>

            <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                <div class="flex items-center gap-4">
                    <div class="rounded-lg bg-blue-50 p-3 text-blue-600 dark:bg-blue-900/30">
                        <x-heroicon-o-scale class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Berat Keluar Hari Ini</p>
                        <p class="text-2xl font-bold">{{ number_format($this->totalNetKgOutToday, 2) }} kg</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
            <a href="{{ \filament()->getUrl() }}/outbound-orders" class="flex items-center justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 hover:ring-primary-500 transition dark:bg-gray-800 dark:ring-gray-700">
                <span class="flex items-center gap-3 font-medium">
                    <x-heroicon-o-clipboard-document-list class="h-5 w-5 text-primary-600" />
                    Daftar Outbound Order
                </span>
                <x-heroicon-o-chevron-right class="h-5 w-5 text-gray-400" />
            </a>
            <a href="{{ \filament()->getUrl() }}/pick-list" class="flex items-center justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 hover:ring-primary-500 transition dark:bg-gray-800 dark:ring-gray-700">
                <span class="flex items-center gap-3 font-medium">
                    <x-heroicon-o-list-bullet class="h-5 w-5 text-primary-600" />
                    Pick List + FIFO
                </span>
                <x-heroicon-o-chevron-right class="h-5 w-5 text-gray-400" />
            </a>
            <a href="{{ \filament()->getUrl() }}/scan-pick" class="flex items-center justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 hover:ring-primary-500 transition dark:bg-gray-800 dark:ring-gray-700">
                <span class="flex items-center gap-3 font-medium">
                    <x-heroicon-o-qr-code class="h-5 w-5 text-primary-600" />
                    Scan Pick
                </span>
                <x-heroicon-o-chevron-right class="h-5 w-5 text-gray-400" />
            </a>
            <a href="{{ \filament()->getUrl() }}/scan-gate-out" class="flex items-center justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 hover:ring-primary-500 transition dark:bg-gray-800 dark:ring-gray-700">
                <span class="flex items-center gap-3 font-medium">
                    <x-heroicon-o-truck class="h-5 w-5 text-primary-600" />
                    Scan Gate-Out
                </span>
                <x-heroicon-o-chevron-right class="h-5 w-5 text-gray-400" />
            </a>
        </div>
    </div>
</x-filament-panels::page>
