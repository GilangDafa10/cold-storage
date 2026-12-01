<x-filament-panels::page>
    @php($gateMobile = auth()->user()->role === \App\UserRole::GATE_SECURITY)
    <div class="wms-outbound-stack wms-scan-workspace wms-outbound-flow wms-confirmation-flow {{ $gateMobile ? 'wms-gate-workspace' : '' }}"
        @if($gateMobile)
            x-data="{
                tab: 'scan', profileOpen: false, online: navigator.onLine, keyboardOpen: false,
                viewportHeight: window.visualViewport?.height ?? window.innerHeight, viewportWidth: window.innerWidth,
                init() {
                    this.handleViewport = () => this.updateKeyboard();
                    window.visualViewport?.addEventListener('resize', this.handleViewport);
                },
                destroy() { window.visualViewport?.removeEventListener('resize', this.handleViewport); },
                updateKeyboard() {
                    const editing = document.activeElement?.matches('input:not([type=hidden]), textarea, [contenteditable=true]');
                    const height = window.visualViewport?.height ?? window.innerHeight;
                    if (this.viewportWidth !== window.innerWidth) { this.viewportHeight = Math.max(window.innerHeight, height); this.viewportWidth = window.innerWidth; }
                    const open = window.innerWidth < 768 && !!editing && Math.max(window.innerHeight, this.viewportHeight) - height > 120;
                    if (!editing) this.viewportHeight = height;
                    if (open && !this.keyboardOpen) this.$nextTick(() => document.activeElement?.scrollIntoView({ block: 'center', behavior: 'smooth' }));
                    this.keyboardOpen = open;
                },
                switchTab(value) { this.tab = value; this.$dispatch('gate-tab-changed'); window.scrollTo({top: 0, behavior: 'smooth'}); }
            }"
            :data-gate-tab="tab" data-gate-tab="scan" :data-keyboard-open="keyboardOpen.toString()"
            @focusin.window="updateKeyboard()" @focusout.window="$nextTick(() => updateKeyboard())" @resize.window="updateKeyboard()"
            @offline.window="online = false" @online.window="online = true"
        @endif>
        @if($gateMobile)
            <header class="wms-gate-header">
                <div class="wms-gate-brand"><img src="{{ asset('images/logo-pt-kent-128.webp') }}" width="42" height="42" alt="PT Kent"><div><strong>PT Kent Cold Storage</strong><small>Gate / Security</small></div></div>
                <button type="button" class="wms-gate-profile-toggle" @click="profileOpen = !profileOpen" :aria-expanded="profileOpen" aria-controls="gate-profile" aria-label="Profil petugas"><x-heroicon-o-user-circle /></button>
                <section id="gate-profile" class="wms-gate-profile" x-show="profileOpen" x-cloak @click.outside="profileOpen = false" @keydown.escape.window="profileOpen = false" aria-label="Profil petugas">
                    <strong>{{ auth()->user()->name }}</strong><small>Gate / Security</small>
                    <form method="POST" action="{{ route('filament.admin.auth.logout') }}">@csrf<button type="submit"><x-heroicon-o-arrow-right-on-rectangle />Keluar akun</button></form>
                </section>
            </header>
            <div class="wms-gate-status" role="status" x-show="!online" x-cloak><span class="is-offline">Offline · Hubungkan internet untuk konfirmasi</span></div>
            <div class="wms-gate-mobile-heading"><div class="wms-gate-title"><h1 x-text="({scan: 'Konfirmasi keluar', waiting: 'Menunggu keluar', history: 'Riwayat keluar'})[tab]">Konfirmasi keluar</h1><span x-show="tab === 'scan'">{{ $this->pendingGateOuts->count() }} menunggu</span></div><p x-text="({scan: 'Pindai cage, lalu konfirmasi keluar gudang.', waiting: 'Cage yang telah diambil dan belum keluar gudang.', history: 'Konfirmasi berhasil pada sesi halaman ini.'})[tab]"></p></div>
            <nav class="wms-gate-nav" aria-label="Navigasi Gate">
                <button type="button" @click="switchTab('scan')" :aria-current="tab === 'scan' ? 'page' : null"><x-heroicon-o-qr-code /><span>Scan</span></button>
                <button type="button" @click="switchTab('waiting')" :aria-current="tab === 'waiting' ? 'page' : null"><x-heroicon-o-truck /><span>Menunggu <b>{{ $this->pendingGateOuts->count() }}</b></span></button>
                <button type="button" @click="switchTab('history')" :aria-current="tab === 'history' ? 'page' : null"><x-heroicon-o-clock /><span>Riwayat <b>{{ $recentGateOuts->count() }}</b></span></button>
            </nav>
        @endif
        <x-scan-workbench label="Antrean dan detail konfirmasi keluar gudang" :queue-count="$this->pendingGateOuts->count()">
            <x-slot:queue>
                <section class="wms-workspace-panel wms-outbound-stack">
                    @if($gateMobile)
                        <h2 class="wms-outbound-title wms-gate-wait-heading">Menunggu keluar</h2>
                    @else
                        <div><h2 class="wms-outbound-title">Menunggu Keluar Gudang ({{ $this->pendingGateOuts->count() }})</h2><p class="wms-outbound-note">Antrean terlama lebih dulu.</p></div>
                    @endif
                    @if ($this->pendingGateOuts->isEmpty())
                        <div class="wms-outbound-empty"><x-heroicon-o-check-circle /><p class="wms-outbound-title">Tidak ada cage yang menunggu keluar gudang.</p><p class="wms-outbound-note">Cage muncul di sini setelah pengambilannya selesai dikonfirmasi.</p></div>
                    @else
                        <x-outbound-compact-queue :queue="$this->pendingGateOuts" mode="gate" :show-wait-time="$gateMobile" :detail-modal="$gateMobile" />
                    @endif
                </section>
            </x-slot:queue>
            <section class="wms-workspace-panel wms-outbound-scan-panel">
                @unless($gateMobile)
                <ol class="wms-scan-progress" aria-label="Tahapan keluar gudang">
                    <li @class(['is-current' => $step === 'cage' && !$selectedPickId, 'is-done' => $step === 'confirm' || $selectedPickId]) @if($step === 'cage' && !$selectedPickId) aria-current="step" @endif><span>1</span>Identifikasi</li>
                    <li @class(['is-current' => $step === 'confirm' || $selectedPickId]) @if($step === 'confirm' || $selectedPickId) aria-current="step" @endif><span>2</span>Konfirmasi</li>
                </ol>
                @endunless
                @if($gateMobile && !$selectedPickId && $status === 'success' && $recentGateOuts->isNotEmpty())
                    @php($latestExit = $recentGateOuts->first())
                    <section class="wms-gate-success" data-outbound-step="gate-success">
                        <div role="status" aria-live="polite">
                            <span class="wms-gate-success-icon"><x-heroicon-o-check-circle /></span>
                            <h2>Berhasil keluar</h2>
                            <strong class="wms-gate-success-code">{{ $latestExit['cage']->cage_id }}</strong>
                            <p>{{ $latestExit['pick']->actualQuantity() }} {{ $latestExit['pick']->quantityUnit() }} · {{ $latestExit['pick']->outboundOrder?->no }}</p>
                            <p class="wms-gate-success-time">Waktu server · <time datetime="{{ $latestExit['at']->toIso8601String() }}">{{ $latestExit['at']->format('d/m/Y H:i:s') }}</time></p>
                            <small>Konfirmasi sudah tersimpan di server.</small>
                        </div>
                        <x-filament::button wire:click="cancelScan" wire:loading.attr="disabled" icon="heroicon-o-qr-code">Scan Berikutnya</x-filament::button>
                    </section>
                @elseif(!$selectedPickId && $step === 'cage')
                    @unless($gateMobile)
                        <header class="wms-scan-stage-heading"><span class="wms-scan-step-number">1</span><div><h2>Identifikasi cage keluar</h2><p>Pindai cage untuk memeriksa pengambilan sebelum mengonfirmasi keluar.</p></div></header>
                    @endunless
                    <div wire:key="gate-scanner"><x-barcode-scan-input :label="$gateMobile ? 'Barcode / QR cage' : 'Pindai barcode/QR cage di pintu keluar'" :status="$status" :message="$message" :capture-first="false" :camera-tile="$gateMobile" :fallback-expanded="true" /></div>
                @elseif(!$selectedPickId && $step === 'confirm')
                    @php($pick = $this->scannedPick)
                    <section class="wms-outbound-stack" data-outbound-step="gate-confirm">
                        <header class="wms-scan-stage-heading">@unless($gateMobile)<span class="wms-scan-step-number">2</span>@endunless<div><h2>Ringkasan keluar gudang</h2><p>Pastikan cage dan transaksi pengambilan sudah sesuai.</p></div></header>
                        @if($gateMobile)
                            <div class="wms-gate-confirm-primary">
                                <div><span>Kode cage</span><h3 class="wms-outbound-cage">{{ $pick?->cage?->cage_id }}</h3></div>
                                <div class="wms-gate-confirm-quantity"><span>Jumlah keluar</span><strong>{{ $pick?->actualQuantity() }} <small>{{ $pick?->quantityUnit() }}</small></strong></div>
                            </div>
                        @else
                            <h3 class="wms-outbound-cage">{{ $pick?->cage?->cage_id }}</h3>
                        @endif
                        <dl class="wms-outbound-meta">
                            <div><dt>Outbound</dt><dd>{{ $pick?->outboundOrder?->no }}</dd></div>
                            <div><dt>SKU</dt><dd>{{ $pick?->cage?->product?->kode }}</dd></div>
                            @if(!$gateMobile)<div><dt>Jumlah keluar</dt><dd>{{ $pick?->actualQuantity() }} {{ $pick?->quantityUnit() }}</dd></div>@endif
                            <div><dt>Diambil</dt><dd>{{ $pick?->picked_at?->format('d/m/Y H:i:s') }}</dd></div>
                        </dl>
                        <p class="wms-outbound-note">Waktu keluar menggunakan jam server saat tombol konfirmasi ditekan.</p>
                        <div class="wms-floor-form">
                            <label for="correction-reason">Alasan koreksi keluar</label>
                            <textarea id="correction-reason" wire:model="exitReason" required minlength="5" maxlength="1000" class="wms-floor-input"></textarea>
                            @error('exitReason')<p class="wms-floor-error">{{ $message }}</p>@enderror
                        </div>
                        <div class="wms-outbound-actions">
                            <x-filament::button wire:click="confirmExit" wire:loading.attr="disabled" wire:target="confirmExit" x-bind:disabled="{{ $gateMobile ? '!online' : 'false' }}" icon="heroicon-o-check">Konfirmasi Keluar Sekarang</x-filament::button>
                            <x-filament::button wire:click="cancelScan" wire:loading.attr="disabled" color="gray" outlined>Batal dan Pindai Ulang</x-filament::button>
                        </div>
                    </section>
                @endif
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
                            <x-filament::button type="button" color="gray" wire:click="cancelScan">Batal</x-filament::button>
                        </div>
                    </form>
                @endif

            </section>

        </x-scan-workbench>
        <div class="wms-gate-alerts">
        @unless($gateMobile)
        @include('filament.partials.pending-gate-outs',['pending'=>app(\App\Services\PendingGateOutService::class)->overdue()->with(['cage.cageAsset','outboundOrder'])->orderBy('picked_at')->limit(3)->get()])
        @endunless
        @php($invoiceReviews = $gateMobile ? collect() : $this->invoiceReviews)
        @if($invoiceReviews->isNotEmpty())
            <x-filament::section heading="Tagihan lama perlu ditinjau">
                <p>Waktu keluar sudah dicatat. Periksa invoice terkait sebelum mencatat hasil peninjauan; nominal invoice tidak diubah oleh tombol ini.</p>
                @foreach($invoiceReviews as $reviewPick)
                    <article id="invoice-review-case-{{ $reviewPick->id }}" class="wms-floor-review" wire:key="invoice-review-{{ $reviewPick->id }}"><strong>{{ $reviewPick->cage?->cage_id }} · {{ $reviewPick->outboundOrder?->no }}</strong>@if($reviewPick->id === $reviewPickId)<x-filament::badge color="primary">Kasus dipilih</x-filament::badge>@endif<p>Keluar {{ $reviewPick->gateout_at?->format('d/m/Y H:i') ?? '-' }}; dicatat {{ $reviewPick->gateout_recorded_at?->format('d/m/Y H:i') }}</p>
                        @if(auth()->user()->role===\App\UserRole::SUPERVISOR)
                            @foreach($reviewPick->invoicesForReview() as $reviewInvoice)<button type="button" class="wms-floor-link" x-on:click="$dispatch('open-record-drawer', { kind: 'invoice', id: {{ $reviewInvoice->id }} })">Periksa {{ $reviewInvoice->no }}</button>@endforeach
                            <form wire:submit="acknowledgeReview({{ $reviewPick->id }})" class="wms-floor-form"><label for="invoice-review-{{ $reviewPick->id }}">Hasil peninjauan / referensi koreksi</label><textarea id="invoice-review-{{ $reviewPick->id }}" wire:model="invoiceReviewNotes.{{ $reviewPick->id }}" required minlength="5" maxlength="1000" class="wms-floor-input"></textarea>@error('invoiceReviewNotes.'.$reviewPick->id)<p class="wms-floor-error">{{ $message }}</p>@enderror<x-filament::button type="submit" wire:loading.attr="disabled" wire:confirm="Pastikan invoice sudah diperiksa dan koreksi yang diperlukan sudah diselesaikan. Tindakan ini tidak mengubah nominal invoice.">Catat Hasil Peninjauan</x-filament::button></form>
                        @else<p>Supervisor perlu memeriksa tagihan terkait.</p>@endif
                    </article>
                @endforeach
                <x-filament::pagination :paginator="$invoiceReviews" />
            </x-filament::section>
        @endif
        </div>
        <section class="wms-workspace-panel wms-outbound-stack wms-gate-history">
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
