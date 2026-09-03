<x-filament-panels::page>
    <div class="space-y-6">
        <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
            <x-wms-mini-stat-card
                href="{{ \filament()->getUrl() }}/customers"
                icon="heroicon-o-users"
                label="Pelanggan"
                :value="$this->totalCustomers"
                color="primary"
            />
            <x-wms-mini-stat-card
                href="{{ \filament()->getUrl() }}/products"
                icon="heroicon-o-cube"
                label="Produk"
                :value="$this->totalProducts"
                color="primary"
            />
            <x-wms-mini-stat-card
                href="{{ \filament()->getUrl() }}/pallet-types"
                icon="heroicon-o-square-3-stack-3d"
                label="Jenis Palet"
                :value="$this->totalPalletTypes"
                color="primary"
            />
            <x-wms-mini-stat-card
                href="{{ \filament()->getUrl() }}/locations"
                icon="heroicon-o-map-pin"
                label="Lokasi"
                :value="$this->totalLocations"
                color="primary"
            />
            <x-wms-mini-stat-card
                href="{{ \filament()->getUrl() }}/rate-cards"
                icon="heroicon-o-currency-dollar"
                label="Tarif"
                :value="$this->totalRateCards"
                color="primary"
            />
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
