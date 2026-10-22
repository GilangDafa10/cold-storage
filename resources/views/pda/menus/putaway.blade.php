<div class="pd-online-menu pd-putaway-approved" x-data="{ list: 'waiting' }">
    <div class="pd-putaway-title"><h1>Peletakan</h1><span>{{ $this->pendingCages->count() }} menunggu</span></div>
    <p class="pd-muted">Pilih cage untuk melihat lokasi tujuannya.</p>
    <section class="pd-putaway-scan">
        @if($this->scannedCage)
            <div class="pd-menu-summary"><strong>{{ $this->scannedCage->cage_id }}</strong><p>{{ $this->scannedCage->product->kode }} · {{ $this->scannedCage->jumlah_dus_awal }} dus</p><small>Lokasi disarankan</small><b>{{ $this->suggestedLocation?->kode ?? 'Belum tersedia' }}</b></div>
        @endif
        @if($step !== 'confirm-reason')
            <x-barcode-scan-input :label="$step === 'cage' ? 'Barcode / QR cage' : 'Barcode / QR lokasi'" :status="$status" :message="$message" :camera-tile="true" />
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
    <div class="pd-putaway-switch" role="tablist" aria-label="Daftar peletakan"><button type="button" role="tab" @click="list = 'waiting'" :aria-selected="list === 'waiting'">Menunggu <b>{{ $this->pendingCages->count() }}</b></button><button type="button" role="tab" @click="list = 'history'" :aria-selected="list === 'history'">Riwayat <b>{{ $this->recentPutaways->count() }}</b></button></div><section x-show="list === 'waiting'"><div class="pd-menu-list">@forelse($this->pendingCages as $row)<button type="button" class="pd-menu-row" wire:key="pda-pending-{{ $row['cage']->id }}" wire:click="scan(@js($row['cage']->cage_id))" wire:loading.attr="disabled"><span><strong>{{ $row['cage']->cage_id }}</strong><small>{{ $row['cage']->product->kode }} · {{ $row['cage']->tgl_masuk->format('d/m/Y') }}</small></span><span><b>{{ $row['suggested']?->kode ?? '—' }}</b><small>Saran lokasi →</small></span></button>@empty<p class="pd-muted">Tidak ada cage menunggu peletakan.</p>@endforelse</div></section>
    <section x-show="list === 'history'" x-cloak><div class="pd-menu-list">@forelse($this->recentPutaways as $row)<article class="pd-menu-row"><span><strong>{{ $row['cage_code'] }}</strong><small>{{ $row['at']->format('d/m/Y H:i') }}</small></span><span><b>{{ $row['location_code'] ?? '—' }}</b><small>{{ $row['reason'] ? (\App\Filament\Pages\ScanPutaway::REASON_LABELS[$row['reason']] ?? $row['reason']) : 'Tersimpan' }}</small></span></article>@empty<p class="pd-muted">Belum ada riwayat peletakan.</p>@endforelse</div></section>
</div>
