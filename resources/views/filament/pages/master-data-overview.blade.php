<x-filament-panels::page>
    <div class="space-y-6">
        <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
            <a href="{{ \filament()->getUrl() }}/customers" class="wms-animate-in block rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 hover:ring-primary-500 transition dark:bg-gray-800 dark:ring-gray-700">
                <div class="flex items-center gap-4">
                    <div class="rounded-lg bg-primary-50 p-3 text-primary-600 dark:bg-primary-900/30">
                        <x-heroicon-o-users class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Pelanggan</p>
                        <p class="text-3xl font-bold">{{ $this->totalCustomers }}</p>
                    </div>
                </div>
            </a>

            <a href="{{ \filament()->getUrl() }}/products" class="wms-animate-in block rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 hover:ring-primary-500 transition dark:bg-gray-800 dark:ring-gray-700">
                <div class="flex items-center gap-4">
                    <div class="rounded-lg bg-primary-50 p-3 text-primary-600 dark:bg-primary-900/30">
                        <x-heroicon-o-cube class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Produk</p>
                        <p class="text-3xl font-bold">{{ $this->totalProducts }}</p>
                    </div>
                </div>
            </a>

            <a href="{{ \filament()->getUrl() }}/pallet-types" class="wms-animate-in block rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 hover:ring-primary-500 transition dark:bg-gray-800 dark:ring-gray-700">
                <div class="flex items-center gap-4">
                    <div class="rounded-lg bg-primary-50 p-3 text-primary-600 dark:bg-primary-900/30">
                        <x-heroicon-o-square-3-stack-3d class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Jenis Palet</p>
                        <p class="text-3xl font-bold">{{ $this->totalPalletTypes }}</p>
                    </div>
                </div>
            </a>

            <a href="{{ \filament()->getUrl() }}/locations" class="wms-animate-in block rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 hover:ring-primary-500 transition dark:bg-gray-800 dark:ring-gray-700">
                <div class="flex items-center gap-4">
                    <div class="rounded-lg bg-primary-50 p-3 text-primary-600 dark:bg-primary-900/30">
                        <x-heroicon-o-map-pin class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Lokasi</p>
                        <p class="text-3xl font-bold">{{ $this->totalLocations }}</p>
                    </div>
                </div>
            </a>

            <a href="{{ \filament()->getUrl() }}/rate-cards" class="wms-animate-in block rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 hover:ring-primary-500 transition dark:bg-gray-800 dark:ring-gray-700">
                <div class="flex items-center gap-4">
                    <div class="rounded-lg bg-primary-50 p-3 text-primary-600 dark:bg-primary-900/30">
                        <x-heroicon-o-currency-dollar class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Tarif</p>
                        <p class="text-3xl font-bold">{{ $this->totalRateCards }}</p>
                    </div>
                </div>
            </a>
        </div>

        {{-- Insight batch (2026-09-02): customer yang ADA tapi belum
             punya RateCard sama sekali -- tidak bisa ditagih dengan
             benar sampai dilengkapi. --}}
        @if ($customersWithoutRateCard->isNotEmpty())
            <div class="wms-animate-in rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                <p class="mb-3 font-medium">Pelanggan Tanpa Master Tarif</p>
                <p class="mb-3 text-xs text-gray-500 dark:text-gray-400">Pelanggan ini belum bisa ditagih dengan benar sampai Master Tarif diisi.</p>
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 dark:border-gray-700">
                            <th class="py-2 text-left font-medium text-gray-500 dark:text-gray-400">Kode</th>
                            <th class="py-2 text-left font-medium text-gray-500 dark:text-gray-400">Nama</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                        @foreach ($customersWithoutRateCard as $customer)
                            <tr>
                                <td class="py-2">{{ $customer->kode }}</td>
                                <td class="py-2">{{ $customer->nama }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-filament-panels::page>
