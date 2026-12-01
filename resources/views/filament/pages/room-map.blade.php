<x-filament-panels::page>
    @push('styles')
        @php($roomMapAssets = clone app(\Illuminate\Foundation\Vite::class))
        {{ $roomMapAssets->useStyleTagAttributes(['blocking' => 'render'])(['resources/js/room-map.js']) }}
    @endpush
    <x-warehouse-tabs active="map" />
    <div class="wms-room-workspace" wire:poll.30s.visible>
        <div data-room-map-source data-refreshed-at="{{ now()->toIso8601String() }}" data-occupancy="{{ json_encode(\App\Models\Location::occupancySummary()) }}"><script type="application/json">@json($this->mapData)</script></div>
        <wms-room-map wire:ignore class="wms-room-map" data-initial-location="{{ request()->integer('location') }}" data-initial-cage="{{ request()->integer('cage') }}">
            <div class="wms-room-layout">
                <section class="wms-room-panel" aria-label="Peta lokasi gudang">
                    <div class="wms-room-controls">
                        <form class="wms-room-search" data-map-search role="search" aria-label="Cari di peta">
                            <label class="sr-only" for="room-map-search">Cari cage atau lokasi</label>
                            <div class="wms-room-search-input"><x-heroicon-o-magnifying-glass width="20" height="20" /><input id="room-map-search" data-search-input type="search" placeholder="Ketik kode cage atau lokasi…" autocomplete="off" aria-controls="room-map-results" aria-expanded="false"><button type="button" data-search-clear aria-label="Hapus pencarian" hidden><x-heroicon-o-x-mark width="20" height="20" /></button></div>
                            <div class="wms-room-search-results" id="room-map-results" data-search-results hidden></div>
                            <span class="sr-only" data-search-status role="status" aria-live="polite"></span>
                        </form>
                        <div class="wms-room-picker"><label class="sr-only" for="floor-room">Kamar</label><select id="floor-room" data-room-select><option value="">Semua Kamar</option>@foreach($this->rooms as $item)<option value="{{ $item }}">Kamar {{ $item }}</option>@endforeach</select></div>
                        <div class="wms-room-picker" data-layout-picker hidden><label class="sr-only" for="room-map-layout">Format lokasi</label><select id="room-map-layout" data-layout-select><option value="block">Denah baru</option><option value="legacy">Lokasi lama</option></select></div>
                        <div class="col-span-full flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                            <p class="wms-room-totals" data-map-totals aria-live="polite"></p>
                            <div class="wms-room-sync" data-map-sync data-stale="false" role="status" aria-live="polite">
                                <span data-map-sync-status>Data tersinkron</span>
                                <time data-map-sync-time></time>
                                <button type="button" data-map-refresh hidden>Coba lagi</button>
                            </div>
                        </div>
                        <div class="wms-room-view-controls">
                            <div class="wms-room-area-picker">
                                <div class="wms-room-modes" role="group" aria-label="Area peta">
                                    <button type="button" data-area="main" aria-pressed="true">Denah utama</button>
                                    <button type="button" data-area="schematic" aria-pressed="false">Area skematis</button>
                                </div>
                            </div>
                            <div class="wms-room-modes" role="group" aria-label="Mode peta"><button type="button" data-mode="2d" aria-pressed="true">2D</button><button type="button" data-mode="3d" aria-pressed="false">3D</button></div>
                        </div>
                    </div>
                    <div class="wms-room-stage" data-stage>
                    <div class="wms-room-toolbar">
                        <button type="button" class="wms-room-back" data-map-back hidden><x-heroicon-o-arrow-left width="20" height="20" /><span data-map-back-label>Lihat Semua Kamar</span></button>
                        <div class="wms-room-tools" role="group" aria-label="Kontrol tampilan peta">
                            <button type="button" data-all-rooms aria-label="Lihat Semua Kamar" title="Lihat Semua Kamar"><x-heroicon-o-squares-2x2 width="20" height="20" /></button>
                            <button type="button" data-zoom="in" aria-label="Perbesar peta" title="Perbesar peta"><x-heroicon-o-magnifying-glass-plus width="20" height="20" /></button>
                            <button type="button" data-zoom="out" aria-label="Perkecil peta" title="Perkecil peta"><x-heroicon-o-magnifying-glass-minus width="20" height="20" /></button>
                            <button type="button" data-reset aria-label="Reset Tampilan" title="Reset Tampilan"><x-heroicon-o-arrow-path width="20" height="20" /></button>
                            <button type="button" data-fullscreen aria-label="Layar Penuh" title="Layar Penuh"><x-heroicon-o-arrows-pointing-out width="20" height="20" /></button>
                        </div>
                    </div>
                        <div class="wms-room-canvas" data-canvas aria-label="Peta 3D gudang. Geser untuk memindahkan peta, cubit atau gunakan tombol untuk memperbesar."></div>
                        <div data-map-labels class="wms-room-map-labels"></div>
                        <div data-row-labels class="wms-room-row-labels" hidden></div>
                        <div data-grid class="wms-room-grid" hidden></div>
                        <div class="wms-room-status" data-status role="status">Memuat peta…</div>
                        <span class="wms-room-gesture" data-gesture><span data-gesture-3d><span class="wms-tab-desktop">Drag kiri: geser · Drag kanan: putar · Scroll: zoom</span><span class="wms-tab-mobile">Geser: pindah peta · Cubit: zoom</span></span><span data-gesture-2d hidden>Geser: pindah denah · Scroll / cubit: zoom</span></span>
                    </div>
                    <section class="wms-room-map-footer" aria-label="Legenda peta">
                        <div class="wms-room-legend"><span data-tone="empty">Kosong</span><span data-tone="occupied">Terisi</span><span data-tone="full">Penuh</span><span data-tone="blocked">Diblokir</span><span data-block-legend data-tone="side-blocked">Akses terhalang</span><span data-block-legend data-tone="unregistered">Belum terdaftar</span></div>
                        <p class="wms-room-layout-note" data-layout-note></p>
                        <div class="wms-room-map-guidance">
                            <p>Klik lokasi untuk melihat detail.</p>
                            <x-info-popover label="Informasi peta" class="wms-room-map-info">
                                    <p data-map-description>Kotak bergaris adalah titik lokasi. Bentuk cage muncul jika lokasi terisi.</p>
                                    <p data-label-help>Pilih kamar untuk melihat kode lokasi lebih besar.</p>
                                    <p data-tone-note>Warna lantai membedakan kamar; warna petak menunjukkan status lokasi.</p>
                                    <p data-3d-note>Bentuk wadah mengikuti Jenis Palet: kayu cokelat, plastik abu-abu kebiruan, cage besi berjeruji perak. Garis hijau menandai pilihan.</p>
                                    <p data-3d-note>Ukuran wadah dan tinggi bangunan bersifat skematis.</p>
                            </x-info-popover>
                        </div>
                    </section>
                </section>
                <div class="wms-room-sidebar">
                    <aside class="wms-room-detail" aria-label="Detail lokasi terpilih">
                        <header class="wms-room-detail-header"><span class="wms-room-eyebrow">DETAIL LOKASI</span>
                        <h3 data-detail-title>Pilih titik lantai</h3>
                        <p data-detail-help>Klik kode atau petak lokasi pada peta untuk melihat detail cage.</p></header>
                        <div data-detail-content hidden>
                            <div class="wms-room-summary"><span data-detail-tone></span><strong data-detail-count></strong></div>
                            <p class="wms-room-note" data-rack-capacity hidden></p>
                            <p class="wms-room-access-note" data-access-note role="status" hidden></p>
                            <h4 class="wms-room-stack-heading" data-stack-heading>Urutan tumpukan cage <span>Atas → bawah</span></h4>
                            <div class="wms-room-stack-preview" data-stack></div>
                            <p data-stack-empty class="wms-room-note" hidden>Lokasi ini kosong.</p>
                            <div data-selected-cage class="wms-room-selected-cage" hidden>
                                <strong data-selected-cage-code></strong>
                                <span data-selected-cage-meta></span>
                            </div>
                            <button type="button" data-open-detail class="wms-room-action">Lihat Detail Cage <x-heroicon-o-arrow-right width="20" height="20" /></button>
                        </div>
                        <div class="wms-room-detail-links">
                            @if(auth()->user()->role->canAccessBackOffice())<a href="{{ \App\Filament\Resources\LocationResource::getUrl() }}" wire:navigate>Kelola Lokasi</a>@endif
                        </div>
                    </aside>
                </div>
            </div>
            <p class="wms-room-notice" data-unmapped-note hidden></p>
        </wms-room-map>
        <noscript><p>Peta interaktif memerlukan JavaScript.</p></noscript>
    </div>
    <x-filament::modal id="room-location-detail" slide-over width="2xl" sticky-header sticky-footer :extra-modal-window-attribute-bag="new \Illuminate\View\ComponentAttributeBag(['class'=>'wms-record-detail-drawer wms-room-compact-drawer'])">
        <x-slot name="heading">
            <span class="wms-room-drawer-title">{{ $this->selectedCage?->cage_id ?? ($this->selectedLocation ? \App\Support\LocationCode::html($this->selectedLocation->kode) : 'Detail lokasi') }}</span>
            @if($this->selectedCage)
                <span class="wms-room-drawer-subtitle">Detail cage</span>
                <span class="wms-room-drawer-badges"><span>{{ $this->selectedCage->status->label() }}</span><span>{{ $this->selectedCage->stock_status }}</span></span>
            @endif
        </x-slot>
        @if($this->selectedCageId)
            @if($cage = $this->selectedCage)
                <div class="wms-room-drawer-summary">
                    <div><span>{{ $this->selectedLocation->isRackSlot() ? 'Level rak '.$this->selectedLocation->rack_level : 'Lokasi · Level '.($cage->stack_position ?? '-') }}</span><strong>{{ \App\Support\LocationCode::html($this->selectedLocation->kode) }}</strong>@if(!$this->selectedLocation->isRackSlot() && $cage->stack_position === 1)<small>Di lantai</small>@endif</div>
                    <div><span>Sisa stok</span><strong>{{ $cage->jumlah_dus_sisa }} dus</strong><small>{{ number_format((float) $cage->net_kg, 2, ',', '.') }} kg</small></div>
                </div>
                <dl class="wms-room-cage-detail">
                    <div><dt>Pelanggan</dt><dd><x-table-value :value="$cage->customer?->nama" /></dd></div>
                    <div><dt>Produk / SKU</dt><dd><x-table-value :value="$cage->product?->kode" /></dd></div>
                    <div><dt>Nomor lot</dt><dd><x-table-value :value="$cage->lot_no" /></dd></div>
                    <div><dt>Jenis palet</dt><dd><x-table-value :value="$cage->cageAsset?->palletType?->nama" /></dd></div>
                    <div class="wms-room-drawer-date"><dt>Tanggal masuk</dt><dd><x-table-value :value="$cage->tgl_masuk?->format('d/m/Y')" /></dd></div>
                    <div class="wms-room-drawer-date"><dt>Kedaluwarsa</dt><dd><x-table-value :value="$cage->expiry_date?->format('d/m/Y')" /></dd></div>
                </dl>
            @else
                <p>Cage sudah tidak berada di lokasi ini. Muat ulang peta untuk melihat posisi terbaru.</p>
            @endif
        @elseif($this->selectedLocation)
            @if($this->selectedLocation->isRackSlot())
                <p>Level rak {{ $this->selectedLocation->rack_level }} · satu posisi untuk satu palet · batas {{ number_format((float) $this->selectedLocation->max_weight_kg, 0, ',', '.') }} kg.</p>
            @else
                <p>Urutan cage dari paling atas. Level 1 adalah cage paling bawah, di lantai; level berikutnya berada di atasnya.</p>
            @endif
            <ol class="wms-floor-stack">@forelse($this->selectedLocation->occupyingCages as $cage)<li><strong>{{ $cage->cage_id }}</strong><span>{{ $this->selectedLocation->isRackSlot() ? 'Level rak '.$this->selectedLocation->rack_level : 'Tumpukan '.($cage->stack_position ?? '-').($cage->stack_position === 1 ? ' (di lantai)' : '') }} · {{ $cage->status->value }}</span><span>{{ $cage->cageAsset?->palletType?->nama ?? 'Jenis belum tercatat' }}</span><span>{{ $cage->product?->kode }} · {{ $cage->jumlah_dus_sisa }} dus</span><span>{{ $cage->customer?->nama }}</span></li>@empty<li>Titik ini kosong.</li>@endforelse</ol>
        @endif
    </x-filament::modal>
</x-filament-panels::page>
