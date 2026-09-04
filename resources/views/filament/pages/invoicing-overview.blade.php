<x-filament-panels::page>
    {{-- Filter periode (2026-09-04) -- lihat catatan lengkap soal urutan
         DOM (di bawah header widget) di inbound-overview.blade.php. --}}
    @if (method_exists($this, 'filtersForm'))
        {{ $this->filtersForm }}
    @endif

    <div class="space-y-6">
        {{-- UI redesign Fase 3 (2026-09-02): 6 kartu angka dulu di sini,
             sekarang InvoicingOverviewStatsWidget + InvoiceStatusChartWidget
             (doughnut breakdown Draft/Terbit/Lunas) -- lihat catatan di
             InvoicingOverview.php::getHeaderWidgets(). --}}

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            {{-- Review #1 D-5: rincian piutang per customer (prd.md §9.2 --
                 "laporan piutang sederhana per customer"), sebelumnya cuma
                 satu kartu angka gabungan. Hanya invoice status Terbit --
                 sama dengan filter di InvoicingOverview::mount(). --}}
            <div class="wms-animate-in rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200">
                <p class="mb-3 font-medium">Piutang per Pelanggan</p>
                @if ($outstandingByCustomer->isEmpty())
                    <p class="text-sm text-gray-500">Tidak ada piutang belum lunas saat ini.</p>
                @else
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200">
                                <th class="py-2 text-left font-medium text-gray-500">Pelanggan</th>
                                <th class="py-2 text-right font-medium text-gray-500">Piutang</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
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

            {{-- Insight batch (2026-09-02): aging piutang -- tidak ada
                 kolom due_date di skema invoices, bucket dihitung dari
                 umur periode_akhir (proxy, bukan tanggal jatuh tempo
                 sungguhan -- lihat komentar di InvoicingOverview.php). --}}
            <div class="wms-animate-in rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200">
                <p class="mb-3 font-medium">Aging Piutang</p>
                <p class="mb-3 text-xs text-gray-500">Dihitung dari umur akhir periode billing (bukan tanggal jatuh tempo).</p>
                <div class="space-y-2 text-sm">
                    @foreach ($agingBuckets as $bucket => $total)
                        <div class="flex items-center justify-between border-b border-gray-100 py-1.5">
                            <span>{{ $bucket }} hari</span>
                            <span class="{{ $bucket === '90+' && $total > 0 ? 'text-danger-600 font-medium' : '' }}">
                                Rp {{ number_format($total, 0, ',', '.') }}
                            </span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- Insight batch (2026-09-02): top customer by nilai invoice
             (semua status, tahun berjalan) -- beda sudut pandang dari
             "Piutang per Pelanggan" di atas (yang cuma status Terbit). --}}
        @if ($topCustomersByValueThisYear->isNotEmpty())
            <div class="wms-animate-in rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200">
                <p class="mb-3 font-medium">Top Pelanggan Tahun Ini (Semua Status)</p>
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200">
                            <th class="py-2 text-left font-medium text-gray-500">Pelanggan</th>
                            <th class="py-2 text-right font-medium text-gray-500">Total Nilai Invoice</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @foreach ($topCustomersByValueThisYear as $row)
                            <tr>
                                <td class="py-2">{{ $row['customer'] }}</td>
                                <td class="py-2 text-right">Rp {{ number_format($row['total'], 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
            <x-wms-quick-link-card
                :href="\filament()->getUrl().'/invoices'"
                icon="heroicon-o-clipboard-document-list"
                label="Daftar Invoice"
            />
            <x-wms-quick-link-card
                :href="\filament()->getUrl().'/billing-period-due'"
                icon="heroicon-o-clock"
                label="Jatuh Tempo Periode"
            />
            <x-wms-quick-link-card
                :href="\filament()->getUrl().'/rate-cards'"
                icon="heroicon-o-currency-dollar"
                label="Master Tarif"
            />
        </div>
    </div>
</x-filament-panels::page>
