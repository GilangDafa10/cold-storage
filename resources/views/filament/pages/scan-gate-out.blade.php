<x-filament-panels::page>
    <div class="wms-outbound-stack wms-scan-workspace">
        <x-scan-workbench label="Antrean dan detail konfirmasi keluar gudang" :queue-count="$this->pendingGateOuts->count()">
            <x-slot:queue>
                <section class="wms-workspace-panel wms-outbound-stack">
                    <div><h2 class="wms-outbound-title">Menunggu Konfirmasi Keluar Gudang ({{ $this->pendingGateOuts->count() }})</h2><p class="wms-outbound-note">Maksimal 20 cage yang paling lama menunggu sejak pengambilan dikonfirmasi.</p></div>
                    @if ($this->pendingGateOuts->isEmpty())
                        <div class="wms-outbound-empty"><x-heroicon-o-check-circle /><p class="wms-outbound-title">Tidak ada cage yang menunggu keluar gudang.</p><p class="wms-outbound-note">Cage muncul di sini setelah pengambilannya selesai dikonfirmasi.</p></div>
                    @else
                        <x-table-row-details>
                            <table class="wms-scan-queue-table">
                                <caption class="sr-only">Cage yang siap dikonfirmasi keluar gudang</caption>
                                <thead><tr><th scope="col">Cage / outbound</th><th scope="col">Diambil</th></tr></thead>
                                <tbody>
                                    @foreach ($this->pendingGateOuts as $pick)
                                        <tr tabindex="0" data-detail-row="true" aria-label="Lihat detail baris" wire:key="gate-queue-{{ $pick->id }}">
                                            <td>
                                                <strong>{{ $pick->cage->cage_id }}</strong>
                                                <span>SKU: {{ $pick->cage->product->kode }}</span>
                                                <span>Pelanggan: {{ $pick->cage->customer->nama }}</span>
                                                <span>Outbound: {{ $pick->outboundOrder->no }}</span>
                                                <div><x-filament::badge color="primary">Siap verifikasi</x-filament::badge></div>
                                                <div>@include('filament.partials.cage-expiry', ['cage' => $pick->cage])</div>
                                            </td>
                                            <td>{{ $pick->picked_at->format('H:i:s') }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </x-table-row-details>
                    @endif
                </section>
            </x-slot:queue>
            <section class="wms-workspace-panel wms-outbound-scan-panel">
                <header class="wms-scan-stage-heading"><span class="wms-scan-step-number"><x-heroicon-o-truck /></span><div><h2>Verifikasi cage sebelum naik truk</h2><p>Pindai cage yang pengambilannya sudah dikonfirmasi. Scan yang sah langsung mencatat barang keluar gudang.</p></div></header>
                <x-barcode-scan-input label="Pindai barcode/QR cage di pintu keluar" :status="$status" :message="$message" />
                <p class="wms-outbound-note">Jika cage ditolak, periksa pesan hasil pemindaian dan selesaikan kendalanya sebelum memindai ulang.</p>
            </section>

        </x-scan-workbench>
        <section class="wms-workspace-panel wms-outbound-stack">
            <div class="wms-outbound-heading"><div><h2 class="wms-outbound-title">Berhasil Keluar Gudang Sesi Ini</h2><p class="wms-outbound-note">Riwayat konfirmasi pada sesi halaman ini.</p></div><span class="wms-outbound-success"><x-heroicon-o-check-circle />{{ $recentGateOuts->count() }} konfirmasi</span></div>
            @if ($recentGateOuts->isEmpty())
                <div class="wms-outbound-empty"><x-heroicon-o-truck /><p class="wms-outbound-note">Belum ada konfirmasi keluar pada sesi ini.</p></div>
            @else
                <div class="wms-outbound-mobile">
                    @foreach ($recentGateOuts as $row)
                        <article class="wms-outbound-queue-card"><div class="wms-outbound-heading"><strong class="wms-outbound-cage">{{ $row['cage']->cage_id }}</strong><span class="wms-outbound-success">Sudah keluar</span></div><dl><div><dt>SKU</dt><dd>{{ $row['cage']->product->kode }}</dd></div><div><dt>Jam</dt><dd>{{ $row['at']->format('H:i:s') }}</dd></div><div><dt>Pelanggan</dt><dd>{{ $row['cage']->customer->nama }}</dd></div></dl></article>
                    @endforeach
                </div>
                <div class="wms-outbound-desktop wms-workspace-scroll">
                    <x-table-row-details>
<table class="wms-workspace-table"><caption class="sr-only">Riwayat konfirmasi keluar gudang sesi ini</caption><thead><tr><th scope="col">Cage ID</th><th scope="col">SKU</th><th scope="col">Pelanggan</th><th scope="col">Jam</th></tr></thead><tbody>
                        @foreach ($recentGateOuts as $row)
                            <tr tabindex="0" data-detail-row="true" aria-label="Lihat detail baris"><td>{{ $row['cage']->cage_id }}</td><td>{{ $row['cage']->product->kode }}</td><td>{{ $row['cage']->customer->nama }}</td><td>{{ $row['at']->format('H:i:s') }}</td></tr>
                        @endforeach
                    </tbody></table>
</x-table-row-details>
                </div>
            @endif
        </section>
    </div>
</x-filament-panels::page>
