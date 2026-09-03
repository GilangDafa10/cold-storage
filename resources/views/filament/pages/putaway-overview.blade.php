<x-filament-panels::page>
    <div class="space-y-6">
        {{-- UI redesign Fase 3 (2026-09-02): 5 kartu angka dulu di sini,
             sekarang PutawayOverviewStatsWidget + OccupancyChartWidget
             (doughnut Kosong/Sebagian/Penuh) -- lihat catatan di
             PutawayOverview.php::getHeaderWidgets(). --}}

        {{-- Insight batch (2026-09-02): breakdown okupansi per chamber --
             OccupancyChartWidget di atas cuma gabungan seluruh gudang,
             ini pecah per chamber supaya kelihatan chamber mana yang
             masih longgar vs sudah sesak. --}}
        @if ($occupancyByChamber->isNotEmpty())
            {{-- Bug ditemukan & diperbaiki (2026-09-02, sweep menyeluruh):
                 bar di bawah SEBELUMNYA tidak kelihatan sama sekali --
                 h-2, bg-danger-500/warning-500/success-500 semuanya class
                 Tailwind yang tidak ada di compiled CSS Filament (lihat
                 catatan panjang di AdminPanelProvider::renderHook()).
                 Diganti inline style, dijamin render apa pun isi bundle
                 CSS-nya. --}}
            <div class="wms-animate-in rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200">
                <p class="mb-3 font-medium">Okupansi per Chamber</p>
                <div class="space-y-3">
                    @foreach ($occupancyByChamber as $row)
                        @php
                            $barColorVar = $row['persen'] >= 90 ? '--danger-500' : ($row['persen'] >= 60 ? '--warning-500' : '--success-500');
                        @endphp
                        <div>
                            <div class="mb-1 flex items-center justify-between text-sm">
                                <span class="font-medium">Chamber {{ $row['chamber'] }}</span>
                                <span class="text-gray-500">{{ $row['terpakai'] }} / {{ $row['kapasitas'] }} ({{ $row['persen'] }}%)</span>
                            </div>
                            <div class="w-full overflow-hidden rounded-full bg-gray-100" style="height: 0.5rem;">
                                <div
                                    class="rounded-full"
                                    style="height: 100%; width: {{ min($row['persen'], 100) }}%; background-color: rgb(var({{ $barColorVar }})); transition: width 700ms;"
                                ></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            @if ($oldestPendingCages->isNotEmpty())
                <div class="wms-animate-in rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200">
                    <p class="mb-3 font-medium">Cage Menunggu Putaway Terlama</p>
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200">
                                <th class="py-2 text-left font-medium text-gray-500">Cage ID</th>
                                <th class="py-2 text-left font-medium text-gray-500">Pelanggan</th>
                                <th class="py-2 text-left font-medium text-gray-500">SKU</th>
                                <th class="py-2 text-left font-medium text-gray-500">Tgl Masuk</th>
                                <th class="py-2 text-right font-medium text-gray-500">Umur</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            @foreach ($oldestPendingCages as $cage)
                                <tr>
                                    <td class="py-2 font-mono">{{ $cage->cage_id }}</td>
                                    <td class="py-2">{{ $cage->customer->nama }}</td>
                                    <td class="py-2">{{ $cage->product->kode }}</td>
                                    <td class="py-2">{{ $cage->tgl_masuk->format('d/m/Y') }}</td>
                                    {{-- Bug ditemukan & diperbaiki (2026-09-02): sama
                                         akar masalah dengan outbound-overview.blade.php
                                         -- diffInDays(now()) menghasilkan angka
                                         desimal mentah, today() sudah midnight. --}}
                                    <td class="py-2 text-right">{{ $cage->tgl_masuk->diffInDays(today()) }} hari</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($holdDamagedCagesInStorage->isNotEmpty())
                <div class="wms-animate-in rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200">
                    <p class="mb-3 font-medium">Cage Hold / Damaged di Gudang</p>
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200">
                                <th class="py-2 text-left font-medium text-gray-500">Cage ID</th>
                                <th class="py-2 text-left font-medium text-gray-500">Lokasi</th>
                                <th class="py-2 text-left font-medium text-gray-500">Pelanggan</th>
                                <th class="py-2 text-right font-medium text-gray-500">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            @foreach ($holdDamagedCagesInStorage as $cage)
                                <tr>
                                    <td class="py-2 font-mono">{{ $cage->cage_id }}</td>
                                    <td class="py-2">{{ $cage->location->kode ?? '—' }}</td>
                                    <td class="py-2">{{ $cage->customer->nama }}</td>
                                    <td class="py-2 text-right text-danger-600">{{ $cage->stock_status }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
            <a href="{{ \filament()->getUrl() }}/scan-putaway" class="wms-animate-in flex items-center justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 wms-hover-ring-primary transition">
                <span class="flex items-center gap-3 font-medium">
                    <x-heroicon-o-qr-code class="h-5 w-5 text-primary-600" />
                    Scan Putaway
                </span>
                <x-heroicon-o-chevron-right class="h-5 w-5 text-gray-400" />
            </a>
            <a href="{{ \filament()->getUrl() }}/occupancy-report" class="wms-animate-in flex items-center justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 wms-hover-ring-primary transition">
                <span class="flex items-center gap-3 font-medium">
                    <x-heroicon-o-chart-pie class="h-5 w-5 text-primary-600" />
                    Laporan Okupansi
                </span>
                <x-heroicon-o-chevron-right class="h-5 w-5 text-gray-400" />
            </a>
        </div>
    </div>
</x-filament-panels::page>
