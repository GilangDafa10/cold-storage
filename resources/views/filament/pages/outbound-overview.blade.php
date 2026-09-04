<x-filament-panels::page>
    {{-- Filter periode (2026-09-04) -- lihat catatan lengkap soal urutan
         DOM (di bawah header widget) di inbound-overview.blade.php. --}}
    @if (method_exists($this, 'filtersForm'))
        {{ $this->filtersForm }}
    @endif

    <div class="space-y-6">
        {{-- UI redesign Fase 3 (2026-09-02): 4 kartu angka dulu di sini,
             sekarang OutboundOverviewStatsWidget -- lihat catatan sama
             di inbound-overview.blade.php. --}}

        @if ($openOrders->isNotEmpty())
            <div class="wms-animate-in rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200">
                <p class="mb-3 font-medium">Outbound Order Masih Berjalan</p>
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200">
                            <th class="py-2 text-left font-medium text-gray-500">No. Order</th>
                            <th class="py-2 text-left font-medium text-gray-500">Pelanggan</th>
                            <th class="py-2 text-left font-medium text-gray-500">Tanggal</th>
                            <th class="py-2 text-left font-medium text-gray-500">Status</th>
                            <th class="py-2 text-right font-medium text-gray-500">Umur</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @foreach ($openOrders as $order)
                            <tr>
                                <td class="py-2 font-medium">{{ $order->no }}</td>
                                <td class="py-2">{{ $order->customer->nama }}</td>
                                <td class="py-2">{{ $order->tanggal->format('d/m/Y') }}</td>
                                <td class="py-2">{{ ucfirst($order->status) }}</td>
                                {{-- Bug ditemukan & diperbaiki (2026-09-02, sweep
                                     menyeluruh): sebelumnya nampilin angka
                                     desimal mentah (mis. "7.431418949213
                                     hari") -- $order->tanggal (kolom DATE,
                                     jam 00:00:00) dibandingkan ke now()
                                     (jam SEKARANG), diffInDays() tidak
                                     membulatkan sendiri. Diganti today()
                                     (sudah jam 00:00:00 juga) -- tanpa
                                     ->startOfDay() manual supaya tidak
                                     ada risiko mutate Carbon instance
                                     $order->tanggal in-place. --}}
                                <td class="py-2 text-right">{{ $order->tanggal->diffInDays(today()) }} hari</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
            <x-wms-quick-link-card
                :href="\filament()->getUrl().'/outbound-orders'"
                icon="heroicon-o-clipboard-document-list"
                label="Daftar Outbound Order"
            />
            <x-wms-quick-link-card
                :href="\filament()->getUrl().'/pick-list'"
                icon="heroicon-o-list-bullet"
                label="Pick List"
            />
            <x-wms-quick-link-card
                :href="\filament()->getUrl().'/scan-pick'"
                icon="heroicon-o-qr-code"
                label="Scan Pick"
            />
            <x-wms-quick-link-card
                :href="\filament()->getUrl().'/scan-gate-out'"
                icon="heroicon-o-truck"
                label="Scan Gate-Out"
            />
        </div>
    </div>
</x-filament-panels::page>
