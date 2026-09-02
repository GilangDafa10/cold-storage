<x-filament-panels::page>
    <div class="space-y-6">
        <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
            <a href="{{ \filament()->getUrl() }}/customers" class="wms-animate-in block rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 wms-hover-ring-primary transition">
                <div class="flex items-center gap-4">
                    <div class="rounded-lg wms-bg-primary-tint p-3 text-primary-600">
                        <x-heroicon-o-users class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Pelanggan</p>
                        <p class="text-3xl font-bold">{{ $this->totalCustomers }}</p>
                    </div>
                </div>
            </a>

            <a href="{{ \filament()->getUrl() }}/products" class="wms-animate-in block rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 wms-hover-ring-primary transition">
                <div class="flex items-center gap-4">
                    <div class="rounded-lg wms-bg-primary-tint p-3 text-primary-600">
                        <x-heroicon-o-cube class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Produk</p>
                        <p class="text-3xl font-bold">{{ $this->totalProducts }}</p>
                    </div>
                </div>
            </a>

            <a href="{{ \filament()->getUrl() }}/pallet-types" class="wms-animate-in block rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 wms-hover-ring-primary transition">
                <div class="flex items-center gap-4">
                    <div class="rounded-lg wms-bg-primary-tint p-3 text-primary-600">
                        <x-heroicon-o-square-3-stack-3d class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Jenis Palet</p>
                        <p class="text-3xl font-bold">{{ $this->totalPalletTypes }}</p>
                    </div>
                </div>
            </a>

            <a href="{{ \filament()->getUrl() }}/locations" class="wms-animate-in block rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 wms-hover-ring-primary transition">
                <div class="flex items-center gap-4">
                    <div class="rounded-lg wms-bg-primary-tint p-3 text-primary-600">
                        <x-heroicon-o-map-pin class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Lokasi</p>
                        <p class="text-3xl font-bold">{{ $this->totalLocations }}</p>
                    </div>
                </div>
            </a>

            <a href="{{ \filament()->getUrl() }}/rate-cards" class="wms-animate-in block rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 wms-hover-ring-primary transition">
                <div class="flex items-center gap-4">
                    <div class="rounded-lg wms-bg-primary-tint p-3 text-primary-600">
                        <x-heroicon-o-currency-dollar class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Tarif</p>
                        <p class="text-3xl font-bold">{{ $this->totalRateCards }}</p>
                    </div>
                </div>
            </a>
        </div>

        {{-- Insight batch (2026-09-02): customer yang ADA tapi belum
             punya RateCard sama sekali -- tidak bisa ditagih dengan
             benar sampai dilengkapi. --}}
        @if ($customersWithoutRateCard->isNotEmpty())
            <div class="wms-animate-in rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200">
                <p class="mb-3 font-medium">Pelanggan Tanpa Master Tarif</p>
                <p class="mb-3 text-xs text-gray-500">Pelanggan ini belum bisa ditagih dengan benar sampai Master Tarif diisi.</p>
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200">
                            <th class="py-2 text-left font-medium text-gray-500">Kode</th>
                            <th class="py-2 text-left font-medium text-gray-500">Nama</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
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
