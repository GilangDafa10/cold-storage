<x-filament-panels::page>
    <a href="{{ route('pda.workspace') }}" class="wms-floor-link">Mode PDA / Offline</a>
    <div class="wms-outbound-stack wms-scan-workspace wms-outbound-flow wms-confirmation-flow">
        @php($queue = $outboundOrderId ? $this->pendingPicks : $this->pendingPicksQueue)
        <x-scan-workbench label="Antrean dan detail pengambilan" :queue-count="$queue->count()">
            <x-slot:queue>
                <section class="wms-workspace-panel wms-outbound-stack">
                    <div>
                        <h2 class="wms-outbound-title">Menunggu Pengambilan ({{ $queue->count() }})</h2>
                        <p class="wms-outbound-note">Antrean terlama lebih dulu.</p>
                    </div>
                    @if ($queue->isEmpty())
                        <div class="wms-outbound-empty"><x-heroicon-o-check-circle /><p class="wms-outbound-title">{{ $outboundOrderId ? 'Semua pengambilan pada pick list sudah dikonfirmasi.' : 'Tidak ada pick list yang menunggu saat ini.' }}</p></div>
                    @else
                        <x-outbound-compact-queue :queue="$queue" mode="pick" />
                    @endif
                    <p class="wms-outbound-note">Periksa expiry dan kondisi sebelum mengambil cage. Cage kedaluwarsa, Hold, atau Damaged tidak boleh diambil. Pindai cage yang memenuhi syarat untuk konfirmasi.</p>
                </section>
            </x-slot:queue>
            <div class="wms-outbound-stack">
                @php($stage = match($step) { 'cage', 'disambiguate' => 1, 'confirm-dus', 'reweigh' => 2, default => 3 })
                <ol class="wms-scan-progress" aria-label="Tahapan pengambilan">
                    @foreach(['Identifikasi', 'Jumlah & timbang', 'Konfirmasi'] as $label)<li @class(['is-current' => $stage === $loop->iteration, 'is-done' => $stage > $loop->iteration]) @if($stage === $loop->iteration) aria-current="step" @endif><span>{{ $loop->iteration }}</span>{{ $label }}</li>@endforeach
                </ol>
                @if ($pick = $this->scannedPick)
                    <section class="wms-workspace-panel wms-outbound-stack" aria-label="Cage yang sedang diproses">
                        <div>
                            <p class="wms-outbound-eyebrow">{{ $this->pickBlockReason ? 'Pengambilan tidak diizinkan' : 'Cage yang dipindai' }}</p>
                            <h2 class="wms-outbound-cage">{{ $pick->cage->cage_id }}</h2>
                        </div>
                        <dl class="wms-outbound-meta">
                            <div><dt>SKU</dt><dd>{{ $pick->cage->product->kode }}</dd></div>
                            <div><dt>Jumlah rencana</dt><dd>{{ $pick->plannedQuantity() }} {{ $pick->quantityUnit() }}</dd></div>
                            <div><dt>Sisa di cage</dt><dd>{{ $pick->isWeightOnly() ? $pick->cage->net_kg : $pick->cage->jumlah_dus_sisa }} {{ $pick->quantityUnit() }}</dd></div>
                        </dl>
                        @include('filament.partials.cage-expiry', ['cage' => $pick->cage])
                        @if ($this->pickBlockReason)
                            <p class="wms-outbound-error" role="alert">{{ $this->pickBlockReason }}</p>
                        @endif
                        <x-filament::button wire:click="cancelScan" color="gray" outlined>Batal dan pindai ulang</x-filament::button>
                    </section>
                @endif

                @if ($step === 'cage')
                    <section class="wms-workspace-panel wms-outbound-scan-panel">
                        <header class="wms-scan-stage-heading"><span class="wms-scan-step-number">1</span><div><h2>Pindai cage pengambilan</h2><p>Cocokkan cage dengan tugas pengambilan sebelum mengonfirmasi jumlah.</p></div></header>
                        <x-barcode-scan-input label="Pindai barcode/QR cage" :status="$status" :message="$message" :capture-first="false" :fallback-expanded="true" />
                    </section>
                @elseif ($step === 'disambiguate')
                    <section class="wms-workspace-panel wms-outbound-stack">
                        <div class="wms-scan-stage-heading"><span class="wms-scan-step-number">1</span><div><h2>Pilih order pengambilan</h2><p class="wms-outbound-note">Cage ini ada di lebih dari satu pick list order yang masih aktif — pilih order yang sesuai dengan tugas Anda:</p></div></div>
                        <div class="wms-outbound-actions">
                            @foreach ($ambiguousPicks as $candidate)
                                <x-filament::button wire:click="chooseAmbiguousPick({{ $candidate['pick_id'] }})" wire:key="candidate-{{ $candidate['pick_id'] }}" color="gray" outlined>{{ $candidate['order_no'] }}</x-filament::button>
                            @endforeach
                            <x-filament::button wire:click="cancelScan" color="gray">Batal dan pindai ulang</x-filament::button>
                        </div>
                    </section>
                @elseif ($step === 'confirm-dus')
                    <section class="wms-workspace-panel wms-outbound-stack" data-outbound-step="quantity">
                        <div class="wms-scan-stage-heading"><span class="wms-scan-step-number">2</span><div><h2>Konfirmasi jumlah pengambilan</h2><p class="wms-outbound-note" id="pick-dus-help">Isi jumlah yang benar-benar diambil. Pengambilan parsial dilanjutkan dengan timbang ulang sisa cage.</p></div></div>
                        @if($this->scannedPick?->isWeightOnly())
                            <label for="pick-kg-actual" class="wms-workspace-label">Berat aktual keluar (kg)</label>
                            <div class="wms-outbound-quantity"><input type="number" id="pick-kg-actual" wire:model="kgAktual" min="0.01" step="0.01" max="{{ $this->scannedPick->net_kg_rencana }}" x-init="$nextTick(() => $el.focus())"><span>kg</span></div>
                        @else
                        <label for="pick-dus-actual" class="wms-workspace-label">Jumlah dus aktual diambil</label>
                        <div class="wms-outbound-quantity"><input type="number" id="pick-dus-actual" wire:model="dusAktual" min="1" max="{{ $this->scannedPick?->cage->jumlah_dus_sisa }}" aria-describedby="pick-dus-help" x-init="$nextTick(() => $el.focus())"><span>dus</span></div>
                        @endif
                        @if ($status === 'error' && $message && $message !== $this->pickBlockReason)
                            <p class="wms-outbound-error" role="alert">{{ $message }}</p>
                        @endif
                        <div class="wms-outbound-actions"><x-filament::button wire:click="confirmDus" wire:loading.attr="disabled" wire:target="confirmDus" :disabled="$this->pickBlockReason !== null" icon="heroicon-o-check">Lanjut</x-filament::button></div>
                    </section>
                @elseif ($step === 'reweigh')
                    <section class="wms-workspace-panel wms-outbound-stack" data-outbound-step="reweigh">
                        <div class="wms-scan-stage-heading"><span class="wms-scan-step-number">2</span><div><h2>Timbang ulang sisa cage</h2><p class="wms-outbound-note">Catat berat aktual sisa barang agar saldo stok tetap sesuai hasil penimbangan.</p></div></div>
                        <p class="wms-outbound-notice">Partial pick — cage sisa ({{ $this->scannedPick?->cage->jumlah_dus_sisa - $dusAktual }} dus) wajib ditimbang ulang.</p>
                        <label for="pick-gross-remaining" class="wms-workspace-label">Berat kotor (gross) sisa cage — kg</label>
                        <div class="wms-outbound-quantity"><input type="number" step="0.01" id="pick-gross-remaining" wire:model="grossBaru" x-init="$nextTick(() => $el.focus())"><span>kg</span></div>
                        @if ($status === 'error' && $message && $message !== $this->pickBlockReason)
                            <p class="wms-outbound-error" role="alert">{{ $message }}</p>
                        @endif
                        <div class="wms-outbound-actions">
                            <x-filament::button wire:click="confirmReweigh" wire:loading.attr="disabled" wire:target="confirmReweigh" :disabled="$this->pickBlockReason !== null" icon="heroicon-o-check">Lanjut ke Konfirmasi</x-filament::button>
                            <x-filament::button wire:click="cancelReweigh" color="gray" outlined>Batal</x-filament::button>
                        </div>
                    </section>
                @elseif ($step === 'confirm')
                    <section class="wms-workspace-panel wms-outbound-stack" data-outbound-step="confirm">
                        <header class="wms-scan-stage-heading"><span class="wms-scan-step-number">3</span><div><h2>Ringkasan pengambilan</h2><p>Periksa data berikut. Pengambilan baru tercatat setelah Simpan.</p></div></header>
                        <dl class="wms-outbound-meta">
                            <div><dt>Outbound</dt><dd>{{ $this->scannedPick?->outboundOrder?->no }}</dd></div>
                            <div><dt>Jumlah diambil</dt><dd>{{ $this->scannedPick?->isWeightOnly() ? $kgAktual : $dusAktual }} {{ $this->scannedPick?->quantityUnit() }}</dd></div>
                            <div><dt>Sisa setelah diambil</dt><dd>{{ $this->scannedPick?->isWeightOnly() ? number_format((float) $this->scannedPick->cage->net_kg - $kgAktual, 2) : $this->scannedPick?->cage->jumlah_dus_sisa - $dusAktual }} {{ $this->scannedPick?->quantityUnit() }}</dd></div>
                            @if($grossBaru !== null)<div><dt>Berat kotor sisa</dt><dd>{{ number_format($grossBaru, 2, ',', '.') }} kg</dd></div>@endif
                        </dl>
                        @if($status === 'error' && $message)<p class="wms-outbound-error" role="alert">{{ $message }}</p>@endif
                        <div class="wms-outbound-actions">
                            <x-filament::button wire:click="savePick" wire:loading.attr="disabled" icon="heroicon-o-check">Simpan Pengambilan</x-filament::button>
                            <x-filament::button wire:click="editQuantity" wire:loading.attr="disabled" color="gray" outlined>Ubah Jumlah</x-filament::button>
                        </div>
                    </section>
                @endif
            </div>

        </x-scan-workbench>
        @if ($recentPicks->isNotEmpty())
            <section class="wms-workspace-panel wms-outbound-stack">
                <div class="wms-outbound-heading"><h2 class="wms-outbound-title">Berhasil Diambil Sesi Ini</h2><span class="wms-outbound-success"><x-heroicon-o-check-circle />{{ $recentPicks->count() }} pengambilan</span></div>
                <div class="wms-outbound-mobile">
                    @foreach ($recentPicks as $row)
                        <article class="wms-outbound-queue-card"><strong class="wms-outbound-cage">{{ $row['cage']->cage_id }}</strong><dl><div><dt>Jumlah aktual</dt><dd><x-table-value :value="$row['pick']->actualQuantity() !== null ? $row['pick']->actualQuantity().' '.$row['pick']->quantityUnit() : null" /></dd></div><div><dt>Berat keluar</dt><dd><x-table-value :value="$row['pick']->net_kg_keluar !== null ? $row['pick']->net_kg_keluar.' kg' : null" /></dd></div><div><dt>Jam</dt><dd>{{ $row['at']->format('H:i:s') }}</dd></div></dl></article>
                    @endforeach
                </div>
                <div class="wms-outbound-desktop wms-workspace-scroll">
                    <x-table-row-details>
<table class="wms-workspace-table"><caption class="sr-only">Riwayat pengambilan sesi ini</caption><thead><tr><th scope="col">Cage ID</th><th scope="col">Jumlah Aktual</th><th scope="col">Berat Keluar (kg)</th><th scope="col">Jam</th></tr></thead><tbody>
                        @foreach ($recentPicks as $row)
                            <tr tabindex="0" data-detail-row="true" aria-label="Lihat detail baris"><td>{{ $row['cage']->cage_id }}</td><td class="wms-number"><x-table-value :value="$row['pick']->actualQuantity() !== null ? $row['pick']->actualQuantity().' '.$row['pick']->quantityUnit() : null" /></td><td class="wms-number"><x-table-value :value="$row['pick']->net_kg_keluar" /></td><td>{{ $row['at']->format('H:i:s') }}</td></tr>
                        @endforeach
                    </tbody></table>
</x-table-row-details>
                </div>
            </section>
        @endif
    </div>
</x-filament-panels::page>
