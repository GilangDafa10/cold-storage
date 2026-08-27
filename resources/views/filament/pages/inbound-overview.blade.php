<x-filament-panels::page>
    <div class="space-y-6">
        <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
            <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                <div class="flex items-center gap-4">
                    <div class="rounded-lg bg-blue-50 p-3 text-blue-600 dark:bg-blue-900/30">
                        <x-heroicon-o-clipboard-document-list class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Inbound Order Hari Ini</p>
                        <p class="text-3xl font-bold">{{ $this->inboundOrdersToday }}</p>
                    </div>
                </div>
            </div>

            <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                <div class="flex items-center gap-4">
                    <div class="rounded-lg bg-blue-50 p-3 text-blue-600 dark:bg-blue-900/30">
                        <x-heroicon-o-cube class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Cage Dibuat Hari Ini</p>
                        <p class="text-3xl font-bold">{{ $this->cagesCreatedToday }}</p>
                    </div>
                </div>
            </div>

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
                    <div class="rounded-lg bg-blue-50 p-3 text-blue-600 dark:bg-blue-900/30">
                        <x-heroicon-o-scale class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Total Berat Bersih Hari Ini</p>
                        <p class="text-2xl font-bold">{{ number_format($this->totalNetKgToday, 2) }} kg</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
            <a href="{{ \filament()->getUrl() }}/inbound-orders" class="flex items-center justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 hover:ring-primary-500 transition dark:bg-gray-800 dark:ring-gray-700">
                <span class="flex items-center gap-3 font-medium">
                    <x-heroicon-o-clipboard-document-list class="h-5 w-5 text-primary-600" />
                    Daftar Inbound Order
                </span>
                <x-heroicon-o-chevron-right class="h-5 w-5 text-gray-400" />
            </a>
            <a href="{{ \filament()->getUrl() }}/penimbangan" class="flex items-center justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 hover:ring-primary-500 transition dark:bg-gray-800 dark:ring-gray-700">
                <span class="flex items-center gap-3 font-medium">
                    <x-heroicon-o-scale class="h-5 w-5 text-primary-600" />
                    Penimbangan & Buat Cage
                </span>
                <x-heroicon-o-chevron-right class="h-5 w-5 text-gray-400" />
            </a>
        </div>
    </div>
</x-filament-panels::page>
