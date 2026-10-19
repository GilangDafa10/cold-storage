<x-filament-panels::page>
    <x-inbound-tabs active="map" />
    @if(auth()->user()->role->canScanPick())<a href="{{ route('pda.workspace') }}" class="wms-floor-link">Simpan peta dan pick list di PDA</a>@endif
    <div class="wms-floor-toolbar"><label for="floor-room">Kamar</label><select id="floor-room" wire:model.live="room" class="wms-floor-select">@foreach($this->rooms as $item)<option value="{{ $item }}">{{ $item }}</option>@endforeach</select><a href="{{ \App\Filament\Pages\MoveCage::getUrl() }}" class="wms-floor-link">Pindah Lokasi</a>@if(auth()->user()->role->canAccessBackOffice())<a href="{{ \App\Filament\Resources\LocationResource::getUrl() }}" class="wms-floor-link">Kelola Lokasi</a>@endif</div>
    <p class="wms-floor-help">Pilih titik lantai untuk melihat cage dari paling atas. Level mengikuti urutan penempatan.</p>
    <div class="wms-floor-legend"><span data-tone="empty">Kosong</span><span data-tone="occupied">Terisi</span><span data-tone="full">Penuh</span><span data-tone="blocked">Diblokir</span></div>
    @php($mapped=$this->locations->whereNotNull('kolom'))
    <div class="wms-floor-map" wire:poll.30s style="--floor-columns: {{ max(1,(int)$mapped->max('kolom')) }}">
        @forelse($mapped->groupBy('baris') as $row=>$locations)
            <section class="wms-floor-row"><h2>Baris {{ $row }}</h2><div class="wms-floor-cells">
                @foreach($locations as $location)
                    <button type="button" wire:click="showLocation({{ $location->id }})" style="grid-column: {{ (int)$location->kolom }}" data-tone="{{ $location->status==='blocked' ? 'blocked' : ($location->isFull($location->occupying_cages_count) ? 'full' : ($location->occupying_cages_count ? 'occupied' : 'empty')) }}" class="wms-floor-cell" aria-label="Lihat tumpukan {{ $location->kode }}"><strong>{{ $location->kode }}</strong><span>Kolom {{ sprintf('%02d',$location->kolom) }}</span><span>{{ $location->occupying_cages_count }} / {{ $location->kapasitas ?? '∞' }} cage</span></button>
                @endforeach
            </div></section>
        @empty<p>Belum ada titik lantai yang dipetakan untuk kamar ini.</p>@endforelse
    </div>
    @if($this->locations->whereNull('kolom')->isNotEmpty())
        <x-filament::section heading="Lokasi lama belum dipetakan"><p>Periksa posisi fisik sebelum menentukan baris dan kolom. Barcode lama tetap dikenali.</p><div class="wms-floor-unmapped">@foreach($this->locations->whereNull('kolom') as $legacy)<button type="button" wire:click="showLocation({{ $legacy->id }})">{{ $legacy->kode }}</button>@endforeach</div></x-filament::section>
    @endif
    <x-filament::modal id="room-location-detail" slide-over width="lg" sticky-header sticky-footer :extra-modal-window-attribute-bag="new \Illuminate\View\ComponentAttributeBag(['class'=>'wms-record-detail-drawer'])">
        <x-slot name="heading">{{ $this->selectedLocation?->kode ?? 'Detail lokasi' }}</x-slot>
        @if($this->selectedLocation)<p>Urutan cage dari paling atas:</p><ol class="wms-floor-stack">@forelse($this->selectedLocation->occupyingCages as $cage)<li><strong>{{ $cage->cage_id }}</strong><span>Level {{ $cage->stack_position ?? '—' }} · {{ $cage->status->value }}</span><span>{{ $cage->product?->kode }} · {{ $cage->jumlah_dus_sisa }} dus</span><span>{{ $cage->customer?->nama }}</span></li>@empty<li>Titik ini kosong.</li>@endforelse</ol>@endif
        <x-slot name="footer"><x-filament::button color="gray" x-on:click="$dispatch('close-modal', { id: 'room-location-detail' })">Tutup</x-filament::button></x-slot>
    </x-filament::modal>
</x-filament-panels::page>
