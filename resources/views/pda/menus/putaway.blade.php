<div class="pd-online-menu pd-putaway-approved" data-pda-form-open="{{ $step !== 'cage' ? 'true' : 'false' }}" x-data="{ list: 'waiting' }">
    <div class="pd-putaway-title"><h1>Peletakan</h1><span>{{ $this->pendingCages->count() }} menunggu</span></div>
    <p class="pd-muted">Taruh cage sesuai label, pindai cage, lalu tekan OK.</p>
    @if($step !== 'cage')<button type="button" class="pd-secondary" wire:click="restartPutaway" wire:loading.attr="disabled">Batalkan peletakan</button>@endif
    <section class="pd-putaway-scan">
        @if($step !== 'cage')
        <div class="pd-menu-step"><div><h2>{{ ['cage' => 'Pindai cage', 'location' => 'Tentukan lokasi', 'confirm' => 'Konfirmasi peletakan'][$step] }}</h2><p>{{ $step === 'confirm' ? 'Periksa cage dan tujuan sebelum menyimpan.' : 'Gunakan barcode/QR atau input manual.' }}</p></div></div>
        @endif
        @if($this->scannedCage)
            <div class="pd-menu-summary"><strong>{{ $this->scannedCage->cage_id }}</strong><p>{{ $this->scannedCage->product->kode }} · {{ $this->scannedCage->jumlah_dus_awal === null ? $this->scannedCage->net_kg.' kg' : $this->scannedCage->jumlah_dus_awal.' dus' }}</p><small>{{ $this->scannedCage->planned_location_id ? 'Lokasi tujuan pada label' : 'Lokasi disarankan' }}</small><b>{{ \App\Support\LocationCode::html($this->suggestedLocation?->kode, 'Belum tersedia') }}</b></div>
        @endif
        @if($step !== 'confirm')
            <div wire:key="pda-putaway-scanner-{{ $step }}"><x-barcode-scan-input :label="$step === 'cage' ? 'Barcode / QR cage' : 'Barcode / QR lokasi'" :status="$status" :message="$message" :camera-tile="true" /></div>
            @if($step === 'location')<p class="pd-menu-hint">Pilih lokasi, lalu periksa ringkasan sebelum menekan Simpan.</p>@endif
        @else
            <div class="pd-menu-summary"><small>Lokasi tujuan</small><b>{{ \App\Support\LocationCode::html($this->scannedLocation?->kode) }}</b></div>
            @if($status === 'error' && $message)<p class="pd-menu-error" role="alert">{{ $message }}</p>@endif
            @if($scannedLocationId !== $suggestedLocationId)
                <fieldset class="pd-menu-reasons"><legend>Alasan perubahan lokasi</legend>@foreach(\App\Filament\Pages\ScanPutaway::REASON_LABELS as $value => $label)<label><input type="radio" wire:model="reason" name="putaway-reason" value="{{ $value }}">{{ $label }}</label>@endforeach</fieldset>
            @else
                <p class="pd-menu-hint">Lokasi tujuan sesuai label atau rekomendasi.</p>
            @endif
            @error('reason')<p class="pd-menu-error" role="alert">{{ $message }}</p>@enderror
            <button type="button" class="pd-primary" wire:click="savePutaway" wire:loading.attr="disabled">{{ $this->scannedCage?->planned_location_id ? 'OK' : 'Simpan peletakan' }}</button><button type="button" class="pd-secondary" wire:click="cancelReason" wire:loading.attr="disabled">Pilih lokasi lain</button>
        @endif
    </section>
    @if($step === 'location')
        <section class="pd-menu-card"><h2>Pilih lokasi tersedia</h2>
            <label class="pd-field" for="pda-putaway-room">Kamar<select id="pda-putaway-room" wire:change="setKamarFilter($event.target.value)"><option value="" @selected(blank($kamarFilter))>Pilih kamar</option>@foreach($this->availableChambers as $kamar)<option value="{{ $kamar }}" @selected($kamarFilter === $kamar)>Kamar {{ $kamar }}</option>@endforeach</select></label>
            <div class="pd-menu-locations">@forelse($this->availableLocations as $location)<button type="button" wire:key="pda-location-{{ $location->id }}" wire:click="pickLocation({{ $location->id }})" wire:loading.attr="disabled"><strong>{{ \App\Support\LocationCode::html($location->kode) }}</strong><small>{{ $location->id === $suggestedLocationId ? 'Disarankan · ' : '' }}{{ $location->sisaKapasitas($location->cages_count) === null ? 'Tanpa batas' : 'Sisa '.max(0, $location->sisaKapasitas($location->cages_count) - $location->inbound_reservations_count) }}</small></button>@empty<p class="pd-muted">Tidak ada lokasi tersedia.</p>@endforelse</div>
        </section>
    @endif
    <div class="pd-putaway-switch" role="tablist" aria-label="Daftar peletakan"><button type="button" role="tab" @click="list = 'waiting'" :aria-selected="list === 'waiting'">Menunggu <b>{{ $this->pendingCages->count() }}</b></button><button type="button" role="tab" @click="list = 'history'" :aria-selected="list === 'history'">Riwayat <b>{{ $this->recentPutaways->count() }}</b></button></div>
    <section x-show="list === 'waiting'"><div class="pd-menu-list">@forelse($this->pendingCages as $row)<button type="button" class="pd-menu-row" wire:key="pda-pending-{{ $row['cage']->id }}" wire:click="selectCage(@js($row['cage']->cage_id))" wire:loading.attr="disabled"><span><strong>{{ $row['cage']->cage_id }}</strong><small>{{ $row['cage']->product->kode }} · {{ $row['cage']->tgl_masuk->format('d/m/Y') }}</small></span><span><b>{{ \App\Support\LocationCode::html($row['suggested']?->kode) }}</b><small>Saran lokasi →</small></span></button>@empty<p class="pd-muted">Tidak ada cage menunggu peletakan.</p>@endforelse</div></section>
    <section x-show="list === 'history'" x-cloak><p class="pd-muted">Riwayat peletakan Anda dalam 3 hari terakhir.</p><div class="pd-menu-list">@forelse($this->recentPutaways as $row)<article class="pd-menu-row"><span><strong>{{ $row['cage_code'] }}</strong><small>{{ $row['at']->format('d/m/Y H:i') }}</small></span><span><b>{{ \App\Support\LocationCode::html($row['location_code']) }}</b><small>{{ $row['reason'] ? (\App\Filament\Pages\ScanPutaway::REASON_LABELS[$row['reason']] ?? $row['reason']) : 'Tersimpan' }}</small></span></article>@empty<p class="pd-muted">Belum ada riwayat peletakan.</p>@endforelse</div></section>
</div>
