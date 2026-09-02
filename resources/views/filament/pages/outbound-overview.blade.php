<x-filament-panels::page>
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
            <a href="{{ \filament()->getUrl() }}/outbound-orders" class="wms-animate-in flex items-center justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 wms-hover-ring-primary transition">
                <span class="flex items-center gap-3 font-medium">
                    <x-heroicon-o-clipboard-document-list class="h-5 w-5 text-primary-600" />
                    Daftar Outbound Order
                </span>
                <x-heroicon-o-chevron-right class="h-5 w-5 text-gray-400" />
            </a>
            <a href="{{ \filament()->getUrl() }}/pick-list" class="wms-animate-in flex items-center justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 wms-hover-ring-primary transition">
                <span class="flex items-center gap-3 font-medium">
                    <x-heroicon-o-list-bullet class="h-5 w-5 text-primary-600" />
                    Pick List
                </span>
                <x-heroicon-o-chevron-right class="h-5 w-5 text-gray-400" />
            </a>
            <a href="{{ \filament()->getUrl() }}/scan-pick" class="wms-animate-in flex items-center justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 wms-hover-ring-primary transition">
                <span class="flex items-center gap-3 font-medium">
                    <x-heroicon-o-qr-code class="h-5 w-5 text-primary-600" />
                    Scan Pick
                </span>
                <x-heroicon-o-chevron-right class="h-5 w-5 text-gray-400" />
            </a>
            <a href="{{ \filament()->getUrl() }}/scan-gate-out" class="wms-animate-in flex items-center justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 wms-hover-ring-primary transition">
                <span class="flex items-center gap-3 font-medium">
                    <x-heroicon-o-truck class="h-5 w-5 text-primary-600" />
                    Scan Gate-Out
                </span>
                <x-heroicon-o-chevron-right class="h-5 w-5 text-gray-400" />
            </a>
        </div>
    </div>
</x-filament-panels::page>
