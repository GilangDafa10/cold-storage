<x-filament-panels::page>
    <div class="space-y-6">
        <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
            <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                <div class="flex items-center gap-4">
                    <div class="rounded-lg bg-blue-50 p-3 text-blue-600 dark:bg-blue-900/30">
                        <x-heroicon-o-document-text class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Invoice Bulan Ini</p>
                        <p class="text-3xl font-bold">{{ $this->invoicesThisMonth }}</p>
                    </div>
                </div>
            </div>

            <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                <div class="flex items-center gap-4">
                    <div class="rounded-lg bg-amber-50 p-3 text-amber-600 dark:bg-amber-900/30">
                        <x-heroicon-o-pencil-square class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Draft</p>
                        <p class="text-3xl font-bold">{{ $this->draftInvoices }}</p>
                    </div>
                </div>
            </div>

            <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                <div class="flex items-center gap-4">
                    <div class="rounded-lg bg-purple-50 p-3 text-purple-600 dark:bg-purple-900/30">
                        <x-heroicon-o-paper-airplane class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Terbit</p>
                        <p class="text-3xl font-bold">{{ $this->issuedInvoices }}</p>
                    </div>
                </div>
            </div>

            <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                <div class="flex items-center gap-4">
                    <div class="rounded-lg bg-green-50 p-3 text-green-600 dark:bg-green-900/30">
                        <x-heroicon-o-check-circle class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Lunas</p>
                        <p class="text-3xl font-bold">{{ $this->paidInvoices }}</p>
                    </div>
                </div>
            </div>

            <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                <div class="flex items-center gap-4">
                    <div class="rounded-lg bg-red-50 p-3 text-red-600 dark:bg-red-900/30">
                        <x-heroicon-o-banknotes class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Piutang Belum Lunas</p>
                        <p class="text-xl font-bold">Rp {{ number_format($this->outstandingReceivables, 0, ',', '.') }}</p>
                    </div>
                </div>
            </div>

            <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                <div class="flex items-center gap-4">
                    <div class="rounded-lg bg-primary-50 p-3 text-primary-600 dark:bg-primary-900/30">
                        <x-heroicon-o-currency-dollar class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Tarif Aktif</p>
                        <p class="text-3xl font-bold">{{ $this->totalRateCards }}</p>
                    </div>
                </div>
            </div>
        </div>

        {{-- Review #1 D-5: rincian piutang per customer (prd.md §9.2 --
             "laporan piutang sederhana per customer"), sebelumnya cuma
             satu kartu angka gabungan. Hanya invoice status Terbit --
             sama dengan filter di InvoicingOverview::mount(). --}}
        <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
            <p class="mb-3 font-medium">Piutang per Customer</p>
            @if ($this->outstandingByCustomer->isEmpty())
                <p class="text-sm text-gray-500 dark:text-gray-400">Tidak ada piutang belum lunas saat ini.</p>
            @else
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 dark:border-gray-700">
                            <th class="py-2 text-left font-medium text-gray-500 dark:text-gray-400">Customer</th>
                            <th class="py-2 text-right font-medium text-gray-500 dark:text-gray-400">Piutang</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                        @foreach ($this->outstandingByCustomer as $row)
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
            <a href="{{ \filament()->getUrl() }}/invoices" class="flex items-center justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 hover:ring-primary-500 transition dark:bg-gray-800 dark:ring-gray-700">
                <span class="flex items-center gap-3 font-medium">
                    <x-heroicon-o-clipboard-document-list class="h-5 w-5 text-primary-600" />
                    Daftar Invoice
                </span>
                <x-heroicon-o-chevron-right class="h-5 w-5 text-gray-400" />
            </a>
            <a href="{{ \filament()->getUrl() }}/laporan-jatuh-tempo-periode" class="flex items-center justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 hover:ring-primary-500 transition dark:bg-gray-800 dark:ring-gray-700">
                <span class="flex items-center gap-3 font-medium">
                    <x-heroicon-o-clock class="h-5 w-5 text-primary-600" />
                    Jatuh Tempo Periode
                </span>
                <x-heroicon-o-chevron-right class="h-5 w-5 text-gray-400" />
            </a>
            <a href="{{ \filament()->getUrl() }}/rate-cards" class="flex items-center justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 hover:ring-primary-500 transition dark:bg-gray-800 dark:ring-gray-700">
                <span class="flex items-center gap-3 font-medium">
                    <x-heroicon-o-currency-dollar class="h-5 w-5 text-primary-600" />
                    Master Tarif
                </span>
                <x-heroicon-o-chevron-right class="h-5 w-5 text-gray-400" />
            </a>
        </div>
    </div>
</x-filament-panels::page>
