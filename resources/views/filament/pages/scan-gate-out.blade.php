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
                                                <span>Diambil {{ $pick->picked_at->format('d/m/Y H:i') }}</span>
                                                @if(auth()->user()->role->canRecordActualGateOut())<button type="button" wire:click="selectPending({{ $pick->id }})" class="wms-floor-link">Catat Waktu Keluar</button>@endif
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
                @if($selectedPickId && auth()->user()->role->canRecordActualGateOut())
                    @php($selectedPick=\App\Models\Pick::with(['cage.cageAsset','outboundOrder'])->find($selectedPickId))
                    <form wire:submit="confirmActualExit" class="wms-floor-form">
                        <h3>Waktu keluar sebenarnya · {{ $selectedPick?->cage?->cage_id }} · {{ $selectedPick?->outboundOrder?->no }}</h3>
                        <label for="actual-exit-at">Tanggal dan jam keluar ({{ config('app.timezone') }})</label><input id="actual-exit-at" type="datetime-local" step="1" min="{{ $selectedPick?->picked_at?->format('Y-m-d\TH:i:s') }}" wire:model="actualExitAt" required aria-describedby="actual-exit-help" class="wms-floor-input">
                        <p id="actual-exit-help" class="wms-floor-help">Diambil {{ $selectedPick?->picked_at?->format('d/m/Y H:i:s') }}. Waktu keluar tidak boleh sebelum pengambilan atau melewati waktu sekarang. Validasi menggunakan jam server.</p>
                        @error('actualExitAt')<p class="wms-floor-error">{{ $message }}</p>@enderror
                        <label for="exit-reason">Alasan pencatatan terlambat</label><textarea id="exit-reason" wire:model="exitReason" required minlength="5" maxlength="1000" class="wms-floor-input"></textarea>
                        @error('exitReason')<p class="wms-floor-error">{{ $message }}</p>@enderror
                        <div class="wms-outbound-actions">
                            <x-filament::button type="submit" wire:loading.attr="disabled">Simpan Waktu Keluar</x-filament::button>
                            <x-filament::button type="button" color="gray" wire:click="$set('selectedPickId', null)">Batal</x-filament::button>
                        </div>
                    </form>
                @endif
                <p class="wms-outbound-note">Jika cage ditolak, periksa pesan hasil pemindaian dan selesaikan kendalanya sebelum memindai ulang.</p>
            </section>

        </x-scan-workbench>
        @include('filament.partials.pending-gate-outs',['pending'=>app(\App\Services\PendingGateOutService::class)->overdue()->with(['cage.cageAsset','outboundOrder'])->orderBy('picked_at')->limit(3)->get()])
        @php($invoiceReviews=app(\App\Services\PendingGateOutService::class)->outstandingReviews()->with(['cage.cageAsset','outboundOrder'])->orderBy('gateout_recorded_at')->limit(3)->get())
        @if($invoiceReviews->isNotEmpty())
            <x-filament::section heading="Tagihan lama perlu ditinjau">
                <p>Waktu keluar sudah dicatat. Periksa invoice terkait sebelum mencatat hasil peninjauan; nominal invoice tidak diubah oleh tombol ini.</p>
                @foreach($invoiceReviews as $reviewPick)
                    <article class="wms-floor-review"><strong>{{ $reviewPick->cage?->cage_id }} · {{ $reviewPick->outboundOrder?->no }}</strong><p>Keluar {{ $reviewPick->gateout_at->format('d/m/Y H:i') }}; dicatat {{ $reviewPick->gateout_recorded_at?->format('d/m/Y H:i') }}</p>
                        @if(auth()->user()->role===\App\UserRole::SUPERVISOR)
                            @foreach($reviewPick->invoicesForReview() as $reviewInvoice)<button type="button" class="wms-floor-link" x-on:click="$dispatch('open-record-drawer', { kind: 'invoice', id: {{ $reviewInvoice->id }} })">Periksa {{ $reviewInvoice->no }}</button>@endforeach
                            <form wire:submit="acknowledgeReview({{ $reviewPick->id }})" class="wms-floor-form"><label for="invoice-review-{{ $reviewPick->id }}">Hasil peninjauan / referensi koreksi</label><textarea id="invoice-review-{{ $reviewPick->id }}" wire:model="invoiceReviewNotes.{{ $reviewPick->id }}" required minlength="5" maxlength="1000" class="wms-floor-input"></textarea>@error('invoiceReviewNotes.'.$reviewPick->id)<p class="wms-floor-error">{{ $message }}</p>@enderror<x-filament::button type="submit" wire:loading.attr="disabled" wire:confirm="Pastikan invoice sudah diperiksa dan koreksi yang diperlukan sudah diselesaikan. Tindakan ini tidak mengubah nominal invoice.">Catat Hasil Peninjauan</x-filament::button></form>
                        @else<p>Supervisor perlu memeriksa tagihan terkait.</p>@endif
                    </article>
                @endforeach
            </x-filament::section>
        @endif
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
