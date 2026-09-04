<x-filament-panels::page>
    {{-- Filter periode (2026-09-04): `<x-filament-panels::page>` SELALU
         merender header widget (InboundOverviewStatsWidget & chart di
         bawah) SEBELUM isi slot ini -- bukan pilihan kami, itu urutan
         tetap vendor/filament/filament/resources/views/components/page/
         index.blade.php. Jadi filter ini muncul di BAWAH kartu angka,
         bukan di atasnya seperti di Home (Home pakai blade khusus
         `filament-panels::pages.dashboard` yang taruh filter duluan).
         Tidak masalah secara fungsi -- kartu & chart tetap reaktif ganti
         begitu filter ini diklik (Livewire diff `#[Reactive] $filters`
         tidak peduli posisi DOM), cuma urutan visualnya beda dari Home. --}}
    @if (method_exists($this, 'filtersForm'))
        {{ $this->filtersForm }}
    @endif

    <div class="space-y-6">
        {{-- UI redesign Fase 3 (2026-09-02): 4 kartu angka dulu di sini,
             sekarang InboundOverviewStatsWidget (StatsOverviewWidget
             resmi Filament, di-render otomatis oleh <x-filament-panels::page>
             lewat getHeaderWidgets() di InboundOverview.php) -- dapat
             sparkline chart & animasi masuk gratis, tidak perlu markup
             kartu tulis tangan lagi di sini. --}}

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            @if ($unfinishedOrders->isNotEmpty())
                <div class="wms-animate-in rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200">
                    <p class="mb-3 font-medium">Inbound Order Belum Selesai</p>
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200">
                                <th class="py-2 text-left font-medium text-gray-500">No. Order</th>
                                <th class="py-2 text-left font-medium text-gray-500">Pelanggan</th>
                                <th class="py-2 text-left font-medium text-gray-500">Tanggal</th>
                                <th class="py-2 text-left font-medium text-gray-500">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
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
                <div class="wms-animate-in rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200">
                    <p class="mb-3 font-medium">Top Supplier Bulan Ini</p>
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200">
                                <th class="py-2 text-left font-medium text-gray-500">Supplier</th>
                                <th class="py-2 text-right font-medium text-gray-500">Jumlah Order</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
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
            <x-wms-quick-link-card
                :href="\filament()->getUrl().'/inbound-orders'"
                icon="heroicon-o-clipboard-document-list"
                label="Daftar Inbound Order"
            />
            <x-wms-quick-link-card
                :href="\filament()->getUrl().'/weighing'"
                icon="heroicon-o-scale"
                label="Penimbangan & Buat Cage"
            />
        </div>
    </div>
</x-filament-panels::page>
