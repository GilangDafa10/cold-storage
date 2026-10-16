<x-filament-panels::page>
    <div class="wms-outbound-stack wms-scan-workspace">
        <div class="wms-outbound-scanner-grid">
            <section class="wms-workspace-panel wms-outbound-scan-panel">
                <div><p class="wms-outbound-eyebrow">Pemeriksaan pintu keluar</p><h2 class="wms-outbound-title">Verifikasi cage sebelum naik truk</h2><p class="wms-outbound-note">Pindai cage yang pengambilannya sudah dikonfirmasi. Scan yang sah langsung mencatat barang keluar gudang.</p></div>
                <x-barcode-scan-input label="Pindai barcode/QR cage di pintu keluar" :status="$status" :message="$message" />
                <p class="wms-outbound-note">Jika cage ditolak, periksa pesan hasil pemindaian dan selesaikan kendalanya sebelum memindai ulang.</p>
            </section>
            <section class="wms-workspace-panel wms-outbound-stack">
                <div><h2 class="wms-outbound-title">Menunggu Konfirmasi Keluar Gudang ({{ $this->pendingGateOuts->count() }})</h2><p class="wms-outbound-note">Maksimal 20 cage yang paling lama menunggu sejak pengambilan dikonfirmasi.</p></div>
                @if ($this->pendingGateOuts->isEmpty())
                    <div class="wms-outbound-empty"><x-heroicon-o-check-circle /><p class="wms-outbound-title">Tidak ada cage yang menunggu keluar gudang.</p><p class="wms-outbound-note">Cage muncul di sini setelah pengambilannya selesai dikonfirmasi.</p></div>
                @else
                    <div class="wms-outbound-mobile">
                        @foreach ($this->pendingGateOuts as $pick)
                            <article class="wms-outbound-queue-card" wire:key="gate-mobile-{{ $pick->id }}">
                                <div class="wms-outbound-heading"><strong class="wms-outbound-cage">{{ $pick->cage->cage_id }}</strong><x-filament::badge color="primary">Siap verifikasi</x-filament::badge></div>
                                <dl><div><dt>SKU</dt><dd>{{ $pick->cage->product->kode }}</dd></div><div><dt>Diambil jam</dt><dd>{{ $pick->picked_at->format('H:i:s') }}</dd></div><div><dt>Pelanggan</dt><dd>{{ $pick->cage->customer->nama }}</dd></div><div><dt>Outbound order</dt><dd>{{ $pick->outboundOrder->no }}</dd></div></dl>
                                @include('filament.partials.cage-expiry', ['cage' => $pick->cage])
                            </article>
                        @endforeach
                    </div>
                    <div class="wms-outbound-desktop wms-workspace-scroll">
                        <x-table-row-details>
<table class="wms-workspace-table"><caption class="sr-only">Cage yang siap dikonfirmasi keluar gudang</caption><thead><tr><th scope="col">Cage ID</th><th scope="col">SKU</th><th scope="col">Pelanggan</th><th scope="col">No. Outbound Order</th><th scope="col">Diambil Jam</th><th scope="col">Expiry</th></tr></thead><tbody>
                            @foreach ($this->pendingGateOuts as $pick)
                                <tr tabindex="0" data-detail-row="true" aria-label="Lihat detail baris" wire:key="gate-desktop-{{ $pick->id }}"><td>{{ $pick->cage->cage_id }}</td><td>{{ $pick->cage->product->kode }}</td><td>{{ $pick->cage->customer->nama }}</td><td>{{ $pick->outboundOrder->no }}</td><td>{{ $pick->picked_at->format('H:i:s') }}</td><td>@include('filament.partials.cage-expiry', ['cage' => $pick->cage])</td></tr>
                            @endforeach
                        </tbody></table>
</x-table-row-details>
                    </div>
                @endif
            </section>
        </div>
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
