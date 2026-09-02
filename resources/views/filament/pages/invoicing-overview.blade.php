<x-filament-panels::page>
    <div class="space-y-6">
        {{-- UI redesign Fase 3 (2026-09-02): 6 kartu angka dulu di sini,
             sekarang InvoicingOverviewStatsWidget + InvoiceStatusChartWidget
             (doughnut breakdown Draft/Terbit/Lunas) -- lihat catatan di
             InvoicingOverview.php::getHeaderWidgets(). --}}

        {{-- Review #1 D-5: rincian piutang per customer (prd.md §9.2 --
             "laporan piutang sederhana per customer"), sebelumnya cuma
             satu kartu angka gabungan. Hanya invoice status Terbit --
             sama dengan filter di InvoicingOverview::mount(). --}}
        <div class="wms-animate-in rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
            <p class="mb-3 font-medium">Piutang per Pelanggan</p>
            @if ($outstandingByCustomer->isEmpty())
                <p class="text-sm text-gray-500 dark:text-gray-400">Tidak ada piutang belum lunas saat ini.</p>
            @else
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 dark:border-gray-700">
                            <th class="py-2 text-left font-medium text-gray-500 dark:text-gray-400">Pelanggan</th>
                            <th class="py-2 text-right font-medium text-gray-500 dark:text-gray-400">Piutang</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                        @foreach ($outstandingByCustomer as $row)
                            <tr>
                                <td class="py-2">{{ $row['customer'] }}</td>
                                <td class="py-2 text-right">Rp {{ number_format($row['total'], 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
            <a href="{{ \filament()->getUrl() }}/invoices" class="wms-animate-in flex items-center justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 hover:ring-primary-500 transition dark:bg-gray-800 dark:ring-gray-700">
                <span class="flex items-center gap-3 font-medium">
                    <x-heroicon-o-clipboard-document-list class="h-5 w-5 text-primary-600" />
                    Daftar Invoice
                </span>
                <x-heroicon-o-chevron-right class="h-5 w-5 text-gray-400" />
            </a>
            <a href="{{ \filament()->getUrl() }}/billing-period-due" class="wms-animate-in flex items-center justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 hover:ring-primary-500 transition dark:bg-gray-800 dark:ring-gray-700">
                <span class="flex items-center gap-3 font-medium">
                    <x-heroicon-o-clock class="h-5 w-5 text-primary-600" />
                    Jatuh Tempo Periode
                </span>
                <x-heroicon-o-chevron-right class="h-5 w-5 text-gray-400" />
            </a>
            <a href="{{ \filament()->getUrl() }}/rate-cards" class="wms-animate-in flex items-center justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 hover:ring-primary-500 transition dark:bg-gray-800 dark:ring-gray-700">
                <span class="flex items-center gap-3 font-medium">
                    <x-heroicon-o-currency-dollar class="h-5 w-5 text-primary-600" />
                    Master Tarif
                </span>
                <x-heroicon-o-chevron-right class="h-5 w-5 text-gray-400" />
            </a>
        </div>
    </div>
</x-filament-panels::page>
