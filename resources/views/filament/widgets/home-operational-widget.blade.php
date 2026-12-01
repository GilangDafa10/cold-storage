<x-filament-widgets::widget class="fi-wi-stats-overview wms-home-overview" wire:poll.60s data-home-refresh="$refresh" data-home-updated-at="{{ now()->toIso8601String() }}">
    @php
        $attention = $this->attentionSummary;
        $summary = $this->operationalSummary;
        $byLocation = $summary['occupancy_mode'] === 'locations';
        $hasOccupancy = in_array($summary['occupancy_mode'], ['locations', 'capacity'], true);
        $occupancy = $byLocation
            ? 100 * $summary['occupancy_occupied_locations'] / $summary['occupancy_locations']
            : $summary['occupancy'];
        $occupancyText = $byLocation
            ? $summary['occupancy_occupied_locations'].' dari '.$summary['occupancy_locations'].' lokasi terisi'
            : number_format($occupancy, $occupancy == (int) $occupancy ? 0 : 1, ',', '.').'%';
    @endphp
    <div class="fi-wi-stats-overview-stats-ctn wms-home-stats grid gap-4">
        @foreach ($this->getCachedStats() as $stat)
            {{ $stat }}
        @endforeach
    </div>

    <div class="wms-home-right">
        <section class="wms-home-occupancy" aria-labelledby="home-occupancy-heading">
            <div class="wms-home-occupancy-heading">
                <h2 id="home-occupancy-heading">Okupansi gudang</h2>
                <span class="wms-home-occupancy-value">
                    @if ($byLocation)
                        <span>{{ number_format($summary['occupancy_occupied_locations'], 0, ',', '.') }} / {{ number_format($summary['occupancy_locations'], 0, ',', '.') }}</span>
                        <small>lokasi terisi</small>
                    @elseif ($hasOccupancy)
                        {{ $occupancyText }}
                    @else
                        <x-table-empty />
                    @endif
                </span>
            </div>
            @if ($hasOccupancy)
                <div class="wms-home-occupancy-track" role="progressbar" aria-label="{{ $byLocation ? 'Lokasi gudang terisi' : 'Kapasitas gudang terpakai' }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ round(max(0, min(100, $occupancy)), 1) }}" aria-valuetext="{{ $occupancyText }}">
                    <span style="width: {{ max(0, min(100, $occupancy)) }}%"></span>
                </div>
            @endif
            @if ($summary['occupancy_mode'] === 'capacity' && $summary['occupancy_unlimited_locations'] > 0)
                <p class="wms-home-occupancy-note">Di luar hitungan: {{ $summary['occupancy_unlimited_locations'] }} lokasi tanpa batas</p>
            @endif
            <div class="wms-home-occupancy-footer">
                <span>
                    @if ($byLocation)
                        {{ $summary['occupancy_occupied_locations'] }} terisi · {{ $summary['occupancy_empty_locations'] }} kosong
                    @elseif ($summary['occupancy_mode'] === 'empty')
                        Belum ada lokasi aktif
                    @elseif ($summary['occupancy_mode'] === 'unavailable')
                        Kapasitas belum tersedia
                    @else
                        {{ $summary['occupancy_empty_locations'] }} lokasi kosong · {{ $summary['occupancy_locations'] }} lokasi aktif
                    @endif
                </span>
                <a href="{{ \App\Filament\Pages\LaporanOkupansi::getUrl() }}" wire:navigate>Lihat okupansi <x-filament::icon icon="heroicon-o-arrow-up-right" /></a>
            </div>
        </section>

        <section id="home-warnings" class="wms-home-attention" aria-labelledby="home-attention-heading">
            <header class="wms-home-attention-heading">
                <div class="flex items-center gap-2">
                    <h2 id="home-attention-heading">Perlu perhatian</h2>
                    <span class="wms-home-attention-count" aria-label="{{ $attention['total'] }} kasus perlu perhatian">{{ $attention['total'] }}</span>
                </div>
            </header>

            @if ($attention['total'])
                <ul class="wms-home-attention-list">
                    @foreach ($attention['items'] as $item)
                        <li class="wms-home-attention-row" wire:key="home-attention-{{ $item['key'] }}" data-kind="{{ $item['kind'] }}">
                            <div class="wms-home-attention-copy">
                                <h3>{{ $item['title'] }}</h3>
                                <p class="wms-home-attention-reference">{{ $item['reference'] }}</p>
                            </div>
                            <div class="wms-home-attention-actions">
                                <span class="wms-home-attention-status" data-tone="{{ $item['tone'] }}">{{ $item['status'] }}</span>
                                <x-filament::icon-button tag="a" :href="$item['url']" wire:navigate color="primary" icon="heroicon-o-arrow-up-right" class="wms-home-attention-action" :label="$item['action'].' '.$item['reference']" />
                            </div>
                        </li>
                    @endforeach
                </ul>
                <footer class="wms-home-attention-footer">
                    <span>Menampilkan {{ $attention['items']->count() }} dari {{ $attention['total'] }} kasus</span>
                    @if ($attention['last_page'] > 1)
                        <nav class="flex items-center gap-2" aria-label="Halaman kasus perlu perhatian">
                            <x-filament::icon-button icon="heroicon-o-chevron-left" label="Kasus sebelumnya" :disabled="$attention['page'] === 1" wire:click="showAttentionPage({{ $attention['page'] - 1 }})" wire:loading.attr="disabled" />
                            <span>{{ $attention['page'] }} / {{ $attention['last_page'] }}</span>
                            <x-filament::icon-button icon="heroicon-o-chevron-right" label="Kasus berikutnya" :disabled="$attention['page'] === $attention['last_page']" wire:click="showAttentionPage({{ $attention['page'] + 1 }})" wire:loading.attr="disabled" />
                        </nav>
                    @endif
                </footer>
            @else
                <div class="wms-home-attention-empty">
                    <x-filament::icon icon="heroicon-o-check-circle" />
                    <div><p>Tidak ada kasus yang perlu ditindaklanjuti</p><span>SKU dan peninjauan tagihan sudah lengkap.</span></div>
                </div>
            @endif
        </section>
    </div>
</x-filament-widgets::widget>
