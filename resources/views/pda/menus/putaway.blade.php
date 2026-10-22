<div class="pd-online-menu">
    <div class="pd-page-heading"><h1>Peletakan</h1></div>
    <p class="pd-muted">Pindai cage, lalu tentukan lokasi penyimpanannya.</p>
    <section class="pd-menu-card">
        <div class="pd-menu-step"><span>{{ $step === 'cage' ? '1' : '2' }}</span><div><h2>{{ $step === 'cage' ? 'Pindai cage' : 'Tentukan lokasi' }}</h2><p>{{ $step === 'cage' ? 'Gunakan barcode atau QR pada cage.' : 'Cocokkan dengan lokasi fisik di kamar.' }}</p></div></div>
        @if($this->scannedCage)
            <div class="pd-menu-summary"><strong>{{ $this->scannedCage->cage_id }}</strong><p>{{ $this->scannedCage->product->kode }} · {{ $this->scannedCage->jumlah_dus_awal }} dus</p><small>Lokasi disarankan</small><b>{{ $this->suggestedLocation?->kode ?? 'Belum tersedia' }}</b></div>
        @endif
        @if($step !== 'confirm-reason')
            <x-barcode-scan-input :label="$step === 'cage' ? 'Barcode / QR cage' : 'Barcode / QR lokasi'" :status="$status" :message="$message" :fallback-expanded="true" />
            @if($step === 'location')<p class="pd-menu-hint">Lokasi sesuai saran langsung tersimpan. Lokasi berbeda memerlukan alasan.</p>@endif
        @else
            <h3>Konfirmasi lokasi berbeda</h3><p class="pd-menu-hint">Tujuan <strong>{{ $this->scannedLocation?->kode }}</strong> · Saran {{ $this->suggestedLocation?->kode ?? '—' }}</p>
            @if($message)<p class="pd-menu-error" role="alert">{{ $message }}</p>@endif
            <fieldset class="pd-menu-reasons"><legend>Alasan perubahan</legend>@foreach(\App\Filament\Pages\ScanPutaway::REASON_LABELS as $value => $label)<label><input type="radio" wire:model="reason" name="putaway-reason" value="{{ $value }}">{{ $label }}</label>@endforeach</fieldset>
            <button type="button" class="pd-primary" wire:click="confirmReason" wire:loading.attr="disabled">Simpan peletakan</button><button type="button" class="pd-secondary" wire:click="cancelReason" wire:loading.attr="disabled">Pilih lokasi lain</button>
        @endif
    </section>
    @if($step === 'location')
        <section class="pd-menu-card"><h2>Pilih lokasi tersedia</h2><div class="pd-menu-chambers">@foreach(array_merge([null], $this->availableChambers) as $kamar)<button type="button" wire:click="setKamarFilter(@js($kamar))" aria-pressed="{{ $kamarFilter === $kamar ? 'true' : 'false' }}">{{ $kamar === null ? 'Semua' : 'Kamar '.$kamar }}</button>@endforeach</div><div class="pd-menu-locations">@forelse($this->availableLocations as $location)<button type="button" wire:key="pda-location-{{ $location->id }}" wire:click="pickLocation({{ $location->id }})" wire:loading.attr="disabled"><strong>{{ $location->kode }}</strong><small>{{ $location->id === $suggestedLocationId ? 'Disarankan · ' : '' }}{{ $location->sisaKapasitas($location->cages_count) === null ? 'Tanpa batas' : 'Sisa '.$location->sisaKapasitas($location->cages_count) }}</small></button>@empty<p class="pd-muted">Tidak ada lokasi tersedia.</p>@endforelse</div></section>
    @endif
    <details class="pd-menu-card" @if($step === 'cage') open @endif><summary>Menunggu peletakan <b>{{ $this->pendingCages->count() }}</b></summary><div class="pd-menu-list">@forelse($this->pendingCages as $row)<button type="button" class="pd-menu-row" wire:key="pda-pending-{{ $row['cage']->id }}" wire:click="scan(@js($row['cage']->cage_id))" wire:loading.attr="disabled"><span><strong>{{ $row['cage']->cage_id }}</strong><small>{{ $row['cage']->product->kode }} · {{ $row['cage']->tgl_masuk->format('d/m/Y') }}</small></span><span><b>{{ $row['suggested']?->kode ?? '—' }}</b><small>Saran lokasi →</small></span></button>@empty<p class="pd-muted">Tidak ada cage menunggu peletakan.</p>@endforelse</div></details>
    <details class="pd-menu-card"><summary>Riwayat peletakan saya <b>{{ $this->recentPutaways->count() }}</b></summary><div class="pd-menu-list">@forelse($this->recentPutaways as $row)<article class="pd-menu-row"><span><strong>{{ $row['cage_code'] }}</strong><small>{{ $row['at']->format('d/m/Y H:i') }}</small></span><span><b>{{ $row['location_code'] ?? '—' }}</b><small>{{ $row['reason'] ? (\App\Filament\Pages\ScanPutaway::REASON_LABELS[$row['reason']] ?? $row['reason']) : 'Tersimpan' }}</small></span></article>@empty<p class="pd-muted">Belum ada riwayat peletakan.</p>@endforelse</div></details>
</div>
