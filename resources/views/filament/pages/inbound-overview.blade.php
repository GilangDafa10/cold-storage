<x-filament-panels::page>
    <div class="space-y-6">
        {{-- UI redesign Fase 3 (2026-09-02): 4 kartu angka dulu di sini,
             sekarang InboundOverviewStatsWidget (StatsOverviewWidget
             resmi Filament, di-render otomatis oleh <x-filament-panels::page>
             lewat getHeaderWidgets() di InboundOverview.php) -- dapat
             sparkline chart & animasi masuk gratis, tidak perlu markup
             kartu tulis tangan lagi di sini. --}}

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            @if ($unfinishedOrders->isNotEmpty())
                <div class="wms-animate-in rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                    <p class="mb-3 font-medium">Inbound Order Belum Selesai</p>
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 dark:border-gray-700">
                                <th class="py-2 text-left font-medium text-gray-500 dark:text-gray-400">No. Order</th>
                                <th class="py-2 text-left font-medium text-gray-500 dark:text-gray-400">Pelanggan</th>
                                <th class="py-2 text-left font-medium text-gray-500 dark:text-gray-400">Tanggal</th>
                                <th class="py-2 text-left font-medium text-gray-500 dark:text-gray-400">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                            @foreach ($unfinishedOrders as $order)
                                <tr>
                                    <td class="py-2 font-medium">{{ $order->no }}</td>
                                    <td class="py-2">{{ $order->customer->nama }}</td>
                                    <td class="py-2">{{ $order->tanggal->format('d/m/Y') }}</td>
                                    <td class="py-2">{{ ucfirst($order->status) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            {{-- Insight batch (2026-09-02): kolom `supplier` di InboundOrder
                 sudah ditangkap sejak awal proyek tapi tidak pernah
                 ditampilkan di layar/laporan manapun sampai sekarang. --}}
            @if ($topSuppliersThisMonth->isNotEmpty())
                <div class="wms-animate-in rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                    <p class="mb-3 font-medium">Top Supplier Bulan Ini</p>
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 dark:border-gray-700">
                                <th class="py-2 text-left font-medium text-gray-500 dark:text-gray-400">Supplier</th>
                                <th class="py-2 text-right font-medium text-gray-500 dark:text-gray-400">Jumlah Order</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                            @foreach ($topSuppliersThisMonth as $row)
                                <tr>
                                    <td class="py-2">{{ $row['supplier'] }}</td>
                                    <td class="py-2 text-right">{{ $row['jumlah_order'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
            <a href="{{ \filament()->getUrl() }}/inbound-orders" class="wms-animate-in flex items-center justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 hover:ring-primary-500 transition dark:bg-gray-800 dark:ring-gray-700">
                <span class="flex items-center gap-3 font-medium">
                    <x-heroicon-o-clipboard-document-list class="h-5 w-5 text-primary-600" />
                    Daftar Inbound Order
                </span>
                <x-heroicon-o-chevron-right class="h-5 w-5 text-gray-400" />
            </a>
            <a href="{{ \filament()->getUrl() }}/weighing" class="wms-animate-in flex items-center justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 hover:ring-primary-500 transition dark:bg-gray-800 dark:ring-gray-700">
                <span class="flex items-center gap-3 font-medium">
                    <x-heroicon-o-scale class="h-5 w-5 text-primary-600" />
                    Penimbangan & Buat Cage
                </span>
                <x-heroicon-o-chevron-right class="h-5 w-5 text-gray-400" />
            </a>
        </div>
    </div>
</x-filament-panels::page>
