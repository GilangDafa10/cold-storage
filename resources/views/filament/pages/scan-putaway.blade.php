<x-filament-panels::page>
    <div class="wms-putaway wms-scan-workspace wms-putaway-desktop-flow">
        <x-inbound-tabs active="putaway" />
        <header class="wms-putaway-mobile-hero">
            <span>INBOUND / PELETAKAN</span>
            <h1>Konfirmasi Peletakan</h1>
            <p>Pindai cage, lalu pindai atau pilih lokasi tujuan penyimpanan.</p>
        </header>

        @if($this->pendingCages->contains(fn ($row) => ($row['cage']->return_pending_at ?? $row['cage']->created_at)?->lt(now()->subMinutes($this->transitWarningMinutes))))
            <p class="wms-invoice-notice" role="status">Ada cage menunggu di transit lebih dari {{ $this->transitWarningMinutes }} menit. Dahulukan antrean terlama.</p>
        @endif
        <x-scan-workbench label="Antrean dan detail peletakan" class="wms-putaway-workspace" :queue-count="$this->pendingCages->count()">
            <x-slot:queue>
                <section class="wms-putaway-panel wms-putaway-queue" aria-labelledby="putaway-queue-heading">
                    <div class="wms-putaway-panel-heading">
                        <h2 id="putaway-queue-heading">Menunggu Peletakan ({{ $this->pendingCages->count() }})</h2>
                        <p>Pilih cage untuk menentukan lokasi.</p>
                    </div>
                    @if ($this->pendingCages->isEmpty())
                        <div class="wms-putaway-empty">
                            <x-heroicon-o-check-circle />
                            <p>Tidak ada cage yang menunggu peletakan.</p>
                            <p>Cage baru dari penimbangan akan muncul di sini.</p>
                        </div>
                    @else
                        <ul class="wms-putaway-queue-list" aria-label="Cage menunggu peletakan">
                            @foreach ($this->pendingCages as $row)
                                <li class="wms-putaway-queue-row" wire:key="pending-cage-{{ $row['cage']->id }}">
                                    <button type="button" class="wms-putaway-queue-select" wire:click="selectCage(@js($row['cage']->cage_id))" wire:loading.attr="disabled" aria-pressed="{{ $scannedCageId === $row['cage']->id ? 'true' : 'false' }}" aria-label="Pilih cage {{ $row['cage']->cage_id }}">
                                        <span class="wms-putaway-queue-top"><strong>{{ $row['cage']->cage_id }}</strong><span class="wms-putaway-queue-location"><x-table-value :value="filled($row['suggested']?->kode) ? \App\Support\LocationCode::html($row['suggested']->kode) : null" /></span></span>
                                        <span class="wms-putaway-queue-meta">{{ $row['cage']->product->kode }} · {{ $row['suggested'] ? 'Lokasi saran' : 'Tidak ada lokasi kosong' }}</span>
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            </x-slot:queue>
            <div class="wms-putaway-main">
                @php($stage = ['cage' => 1, 'location' => 2, 'confirm' => 3][$step])
                <ol class="wms-putaway-desktop-steps" aria-label="Langkah {{ $stage }} dari 3">
                    @foreach ([1 => 'Cage', 2 => 'Lokasi', 3 => 'Konfirmasi'] as $number => $label)
                        <li @class(['is-current' => $stage === $number, 'is-done' => $stage > $number]) @if($stage === $number) aria-current="step" @endif><span>{{ $number }}</span>{{ $label }}</li>
                    @endforeach
                </ol>
                <header class="wms-scan-stage-heading">
                    <span class="wms-scan-step-number">{{ $stage }}</span>
                    <div>
                        <h2>{{ ['cage' => 'Identifikasi cage', 'location' => 'Pilih lokasi', 'confirm' => 'Konfirmasi peletakan'][$step] }}</h2>
                        <p>{{ ['cage' => 'Pilih dari antrean atau pindai kode cage.', 'location' => 'Periksa lokasi tujuan penyimpanannya.', 'confirm' => 'Pastikan cage dan lokasi sesuai kondisi fisik.'][$step] }}</p>
                    </div>
                </header>
                @if ($this->scannedCage)
                    <section class="wms-putaway-cage" aria-labelledby="putaway-cage-heading">
                        <div>
                            <h2 id="putaway-cage-heading">Cage {{ $this->scannedCage->cage_id }}</h2>
                            <p>{{ $this->scannedCage->product->kode }} — {{ $this->scannedCage->product->deskripsi }}</p>
                            <span class="wms-putaway-cage-quantity">{{ $this->scannedCage->jumlah_dus_awal }} dus</span>
                        </div>
                        <dl class="wms-putaway-suggestion">
                            <dt>Lokasi disarankan</dt>
                            <dd>{{ \App\Support\LocationCode::html($this->suggestedLocation?->kode ?? 'Belum tersedia') }}</dd>
                        </dl>
                    </section>
                @endif

                @if ($step !== 'confirm')
                    <section class="wms-putaway-panel wms-putaway-scanner" aria-label="Pemindaian peletakan">
                        <div wire:key="putaway-scanner-{{ $step }}"><x-barcode-scan-input
                            :label="$step === 'cage' ? 'Pindai barcode/QR cage' : 'Pindai / ketik barcode/QR lokasi'"
                            :status="$status"
                            :message="$message"
                            :fallback-expanded="true"
                            :capture-first="false"
                            :scan-step="$step"
                        /></div>
                        @if ($step === 'location')
                            <p class="wms-putaway-save-hint">Memilih lokasi belum menyimpan peletakan. Periksa kembali pada langkah konfirmasi.</p>
                        @endif
                    </section>

                    @if ($step === 'location')
                        <section class="wms-putaway-panel" data-testid="pilih-lokasi" aria-labelledby="putaway-location-heading">
                            <div class="wms-putaway-panel-heading">
                                <h2 id="putaway-location-heading">Atau pilih lokasi tersedia</h2>
                                <p>Pilih tujuan peletakan jika tidak menggunakan scanner lokasi.</p>
                            </div>
                            <div class="wms-putaway-room-field">
                                <label for="putaway-room">Kamar</label>
                                <select id="putaway-room" class="wms-floor-select" wire:change="setKamarFilter($event.target.value)">
                                    <option value="" @selected(blank($kamarFilter))>Pilih kamar</option>
                                    @foreach ($this->availableChambers as $kamar)
                                        <option value="{{ $kamar }}" @selected($kamarFilter === $kamar)>Kamar {{ $kamar }}</option>
                                    @endforeach
                                </select>
                            </div>
                            @if ($this->availableLocations->isEmpty())
                                <p class="wms-putaway-empty">Tidak ada lokasi tersedia{{ $kamarFilter ? ' di kamar '.$kamarFilter : '' }}.</p>
                            @else
                                @php($locationOptions = $this->availableLocations->map(fn ($location) => ['id' => $location->id, 'row' => (string) ($location->baris ?: 'Tanpa baris'), 'column' => (string) ($location->kolom ?: $location->kode), 'code' => $location->kode, 'capacity' => $location->sisaKapasitas($location->cages_count)])->values())
                                <div class="wms-putaway-coordinate-picker" wire:key="putaway-coordinates-{{ $scannedCageId }}-{{ $kamarFilter }}" x-data="{
                                    locations: @js($locationOptions),
                                    chosenId: @js($this->availableLocations->firstWhere('id', $suggestedLocationId)?->id ?? $this->availableLocations->first()?->id),
                                    get chosen() { return this.locations.find(l => l.id == this.chosenId); },
                                    get rows() { return [...new Set(this.locations.map(l => l.row))].sort((a,b) => a.localeCompare(b, undefined, { numeric: true })); },
                                    get columns() { return this.locations.filter(l => l.row === this.chosen?.row).sort((a,b) => a.column.localeCompare(b.column, undefined, { numeric: true })); },
                                    chooseRow(value) { this.chosenId = this.locations.find(l => l.row === value)?.id; }
                                }">
                                    <div class="wms-putaway-coordinate-fields">
                                        <label><span>Baris</span><select class="wms-floor-select" aria-label="Baris" :value="chosen?.row" @change="chooseRow($event.target.value)"><template x-for="row in rows" :key="row"><option :value="row" :selected="row === chosen?.row" x-text="row"></option></template></select></label>
                                        <label><span>Kolom</span><select class="wms-floor-select" aria-label="Kolom" x-model="chosenId"><template x-for="location in columns" :key="location.id"><option :value="location.id" x-text="location.column"></option></template></select></label>
                                    </div>
                                    <p class="wms-putaway-coordinate-summary"><strong x-text="chosen?.code"></strong><span x-text="chosen?.capacity === null ? ' · Kapasitas tidak dibatasi' : ' · Sisa ' + chosen?.capacity + ' cage'"></span></p>
                                    <div class="wms-putaway-desktop-actions">
                                        <x-filament::button wire:click="restartPutaway" color="gray" outlined>Ganti cage</x-filament::button>
                                        <button type="button" class="wms-scan-submit" @click="$wire.pickLocation(Number(chosenId))" :disabled="!chosenId" wire:loading.attr="disabled">Periksa peletakan <x-heroicon-o-arrow-right /></button>
                                    </div>
                                </div>
                            @endif
                        </section>
                    @endif
                @else
                    <section class="wms-putaway-panel" aria-labelledby="putaway-confirm-heading" data-testid="putaway-confirm" wire:key="putaway-confirm-{{ $scannedCageId }}-{{ $scannedLocationId }}" x-data="{ checked: false }">
                        <div class="wms-putaway-panel-heading">
                            <h2 id="putaway-confirm-heading">Ringkasan peletakan</h2>
                            <p>Data baru tersimpan setelah Anda menekan Konfirmasi peletakan.</p>
                        </div>
                        <dl class="wms-putaway-confirm-summary">
                            <div><dt>Cage</dt><dd>{{ $this->scannedCage?->cage_id }}</dd></div>
                            <div><dt>Lokasi tujuan</dt><dd>{{ \App\Support\LocationCode::html($this->scannedLocation?->kode) }}</dd></div>
                            <div><dt>Pelanggan</dt><dd>{{ $this->scannedCage?->customer?->nama }}</dd></div>
                            <div><dt>Jumlah</dt><dd>{{ $this->scannedCage?->jumlah_dus_sisa }} dus</dd></div>
                        </dl>
                        @if ($status === 'error' && $message)
                            <p class="wms-putaway-reason-feedback" role="alert">{{ $message }}</p>
                        @endif
                        @if($this->storageWarning)<p class="wms-putaway-reason-feedback" role="alert">{{ $this->storageWarning }}</p>@endif
                        @if ($this->requiresLocationReason)
                            <p class="wms-putaway-save-hint">Tujuan berbeda dari lokasi disarankan. Pilih alasan perubahan.</p>
                            <fieldset class="wms-putaway-reasons">
                                <legend>Alasan perubahan lokasi <span aria-hidden="true">*</span></legend>
                                @foreach (\App\Filament\Pages\ScanPutaway::REASON_LABELS as $value => $label)
                                    <label class="wms-putaway-reason">
                                        <input type="radio" wire:model="reason" name="putaway-reason" value="{{ $value }}" required>
                                        <span>{{ $label }}</span>
                                    </label>
                                @endforeach
                            </fieldset>
                        @else
                            <p class="wms-putaway-save-hint">Lokasi tujuan sesuai rekomendasi.</p>
                        @endif
                        <label class="wms-putaway-physical-check"><input type="checkbox" x-model="checked">Saya sudah memeriksa cage dan lokasi tujuan.</label>
                        <div class="wms-putaway-reason-actions">
                            <x-filament::button wire:click="savePutaway" wire:loading.attr="disabled" x-bind:disabled="!checked" icon="heroicon-o-check">Konfirmasi peletakan</x-filament::button>
                            <x-filament::button wire:click="cancelReason" wire:loading.attr="disabled" color="gray" outlined icon="heroicon-o-arrow-uturn-left">Ubah Lokasi</x-filament::button>
                        </div>
                    </section>
                @endif
            </div>
        </x-scan-workbench>

        <section class="wms-putaway-panel wms-putaway-recent" aria-labelledby="putaway-recent-heading">
            <div class="wms-putaway-panel-heading">
                <h2 id="putaway-recent-heading"><x-heroicon-o-check-circle /> Riwayat Peletakan Saya</h2>
                <p>Riwayat peletakan Anda dalam 3 hari terakhir.</p>
            </div>
            <div class="wms-putaway-table-scroll" role="region" aria-label="Riwayat peletakan tersimpan" tabindex="0">
                <x-table-row-details>
                    <table class="wms-putaway-table">
                        <thead><tr><th scope="col">Cage ID</th><th scope="col">Lokasi</th><th scope="col">Alasan Override</th><th scope="col">Tanggal &amp; waktu</th></tr></thead>
                        <tbody>
                            @forelse ($this->recentPutaways as $row)
                                <tr tabindex="0" data-detail-row="true" aria-label="Lihat detail baris">
                                    <td>@if ($row['cage'])<button type="button" x-on:click="$dispatch('open-record-drawer', { kind: 'cage', id: {{ $row['cage']->id }} })">{{ $row['cage_code'] }}</button>@else{{ $row['cage_code'] }}@endif</td>
                                    <td><x-table-value :value="filled($row['location_code'] ?? null) ? \App\Support\LocationCode::html($row['location_code']) : null" /></td>
                                    <td><x-table-value :value="\App\Filament\Pages\ScanPutaway::REASON_LABELS[$row['reason']] ?? $row['reason']" /></td>
                                    <td>{{ $row['at']->format('d/m/Y H:i:s') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="wms-putaway-history-empty">Belum ada peletakan Anda dalam 3 hari terakhir.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </x-table-row-details>
            </div>
        </section>
    </div>
</x-filament-panels::page>
