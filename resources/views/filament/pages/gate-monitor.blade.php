<x-filament-panels::page>
    @php
        $rows = $this->monitorRows;
        $counts = $this->monitorCounts;
        $columns = ['vehicle' => 'Kendaraan', 'order' => 'No. Outbound', 'date' => 'Tanggal outbound', 'customer' => 'Pelanggan', 'destination' => 'Tujuan', 'loading' => 'Pemuatan', 'status' => 'Status pengiriman', 'time' => 'Pemuatan terakhir', 'cage' => 'Cage', 'sku' => 'SKU', 'description' => 'Deskripsi', 'planned' => 'Jumlah rencana', 'actual' => 'Aktual dimuat', 'operator' => 'Petugas', 'cage_status' => 'Status pemuatan cage'];
    @endphp
    <div class="wms-gate-workspace gate-ui" x-data="gateMonitor" @offline.window="online=false" @online.window="online=true; $wire.refreshMonitor()" wire:poll.60s="refreshMonitor" data-refreshed-at="{{ now()->timezone('Asia/Jakarta')->format('H:i:s') }}">
        <header class="gate-app-header">
            <div class="gate-header-inner">
                <div class="gate-brand"><img src="{{ asset('images/logo-pt-kent-128.webp') }}" width="44" height="44" alt="PT Kent"><div><strong>PT Kent Cold Storage</strong><small><span class="gate-brand-desktop">Warehouse Management System</span><span class="gate-brand-mobile">Gate / Security</span></small></div></div>
                <div class="gate-header-actions"><span>Gate / Security</span><button type="button" class="gate-profile-button" @click="profileOpen=!profileOpen" :aria-expanded="profileOpen" aria-label="Profil petugas"><x-heroicon-o-user-circle /></button></div>
                <section class="gate-profile-menu" x-show="profileOpen" x-cloak @click.outside="profileOpen=false" @keydown.escape.window="profileOpen=false"><strong>{{ auth()->user()->name }}</strong><small>Gate / Security</small><form method="POST" action="{{ route('filament.admin.auth.logout') }}">@csrf<button type="submit"><x-heroicon-o-arrow-right-on-rectangle />Keluar akun</button></form></section>
            </div>
        </header>
        <div class="gate-page">
            <header class="gate-heading"><div><h1>Pantauan Keluar</h1><p>Pantau kesiapan dan hasil pemuatan dari loading dock.</p></div><time>{{ now()->timezone('Asia/Jakarta')->translatedFormat('l, d F Y') }}</time></header>
            <div class="gate-connection-warning" x-show="!online || failed" x-cloak role="status"><x-heroicon-o-wifi /><div><strong x-text="!online ? 'Koneksi terputus' : 'Pantauan belum berhasil diperbarui'"></strong><p>Menampilkan data terakhir tersimpan. Status pemuatan mungkin sudah berubah.</p></div></div>
            <section aria-label="Daftar pengiriman" class="gate-monitor-section">
                <div class="gate-status-row">
                    <x-filament::tabs class="kent-status-tabs gate-status-tabs" aria-label="Status pemuatan">
                        @foreach(['all' => 'Semua', 'waiting' => 'Menunggu dimuat', 'out' => 'Selesai dimuat'] as $stage => $label)
                            <x-filament::tabs.item :active="$monitorStage === $stage" :aria-selected="$monitorStage === $stage ? 'true' : 'false'" :badge="$counts[$stage]" wire:click="setMonitorStage('{{ $stage }}')">{{ $label }}</x-filament::tabs.item>
                        @endforeach
                    </x-filament::tabs>
                </div>
                <div class="fi-ta gate-table-panel"><div class="fi-ta-ctn {{ $monitorStage === 'all' ? 'gate-first-tab' : '' }}">
                    <div class="gate-toolbar">
                        <div class="gate-search"><x-heroicon-o-magnifying-glass /><input type="search" wire:model.live.debounce.400ms="monitorSearch" aria-label="Cari pengiriman" placeholder="Cari kendaraan, outbound, pelanggan…"></div>
                        <div class="gate-period-switch" role="group" aria-label="Periode cepat">
                            @foreach(['last3' => ['3d', '3 hari terakhir'], 'last7' => ['7d', '7 hari terakhir'], 'month' => ['1m', '1 bulan terakhir']] as $period => [$shortLabel, $periodLabel])
                                <button type="button" wire:click="selectMonitorPeriod('{{ $period }}')" wire:loading.attr="disabled" wire:target="selectMonitorPeriod" class="{{ $monitorDate === $period ? 'is-active' : '' }}" aria-pressed="{{ $monitorDate === $period ? 'true' : 'false' }}" title="{{ $periodLabel }}">{{ $shortLabel }}</button>
                            @endforeach
                        </div>
                        <button type="button" class="gate-reset gate-desktop-control" wire:click="resetMonitorFilters" aria-label="Reset pencarian dan filter" title="Reset pencarian dan filter"><x-heroicon-o-arrow-path /></button>
                        <div class="gate-column-picker gate-desktop-control"><x-filament::button color="gray" icon="heroicon-o-view-columns" @click="columnsOpen=!columnsOpen" x-bind:aria-expanded="columnsOpen">Kolom</x-filament::button><div class="gate-columns-menu" x-show="columnsOpen" x-cloak @click.outside="columnsOpen=false" @keydown.escape.window="columnsOpen=false"><strong>Kolom yang ditampilkan</strong>@foreach($columns as $key => $label)@if($key !== 'vehicle')<label><input type="checkbox" x-model="columns.{{ $key }}">{{ $label }}</label>@endif @endforeach</div></div>
                    </div>
                    <div class="fi-ta-content gate-desktop-table"><table class="fi-ta-table gate-monitor-table"><caption class="sr-only">Pengiriman dan rincian pemuatan cage</caption><thead><tr>@foreach($columns as $key => $label)<th class="fi-ta-header-cell" x-show="columns.{{ $key }}"><span class="fi-ta-header-cell-label">{{ $label }}</span></th>@endforeach</tr></thead>
                        @forelse($rows as $order)
                            @php($summary = $this->monitorSummary($order))
                            <tbody wire:key="gate-table-{{ $order->id }}" data-gate-order="{{ $order->id }}">
                                @foreach($order->picks as $pick)
                                    <tr wire:key="gate-table-pick-{{ $pick->id }}">
                                        @if($loop->first)
                                            <td x-show="columns.vehicle" rowspan="{{ $order->picks->count() }}"><strong class="gate-vehicle">{{ $order->no_kendaraan ?: 'Belum diisi' }}</strong></td>
                                            <td x-show="columns.order" rowspan="{{ $order->picks->count() }}"><strong>{{ $order->no }}</strong></td>
                                            <td x-show="columns.date" rowspan="{{ $order->picks->count() }}"><x-table-value :value="$order->tanggal?->format('d/m/Y')" /></td>
                                            <td x-show="columns.customer" rowspan="{{ $order->picks->count() }}" class="gate-table-customer"><x-table-value :value="$order->customer?->nama" /></td>
                                            <td x-show="columns.destination" rowspan="{{ $order->picks->count() }}"><x-table-value :value="$order->tujuan" /></td>
                                            <td x-show="columns.loading" rowspan="{{ $order->picks->count() }}"><span>{{ $summary['loaded'] }}/{{ $summary['total'] }} cage dimuat</span><span class="gate-load-track"><span style="width:{{ $summary['total'] ? $summary['loaded'] / $summary['total'] * 100 : 0 }}%" class="{{ $summary['complete'] ? 'is-complete' : '' }}"></span></span></td>
                                            <td x-show="columns.status" rowspan="{{ $order->picks->count() }}"><x-filament::badge :color="$summary['complete'] ? 'success' : 'warning'">{{ $summary['label'] }}</x-filament::badge></td>
                                            <td x-show="columns.time" rowspan="{{ $order->picks->count() }}">@if($summary['time']){{ $summary['time']->timezone('Asia/Jakarta')->format('H:i:s') }} WIB<small>{{ $summary['time']->timezone('Asia/Jakarta')->format('d/m/Y') }}</small>@else <x-table-empty /> @endif</td>
                                        @endif
                                        <td x-show="columns.cage">@if(filled($pick->cage?->cage_id))<strong class="gate-vehicle">{{ $pick->cage->cage_id }}</strong>@else <x-table-empty /> @endif</td>
                                        <td x-show="columns.sku"><x-table-value :value="$pick->cage?->product?->kode" /></td>
                                        <td x-show="columns.description" class="gate-table-description"><x-table-value :value="$pick->cage?->product?->deskripsi" /></td>
                                        <td x-show="columns.planned">{{ $pick->plannedQuantity() }} {{ $pick->quantityUnit() }}</td>
                                        <td x-show="columns.actual">@if(!$pick->gateout_at)Belum tercatat@elseif($pick->actualQuantity() !== null){{ $pick->actualQuantity() }} {{ $pick->quantityUnit() }}@else <x-table-empty /> @endif</td>
                                        <td x-show="columns.operator"><x-table-value :value="$pick->gateout_at ? ($pick->gateoutBy?->name ?: $pick->pickedBy?->name) : null" /></td>
                                        <td x-show="columns.cage_status"><x-filament::badge :color="$pick->gateout_at ? 'success' : 'warning'">{{ $pick->gateout_at ? 'Sudah dimuat' : ($pick->picked_at ? 'Perlu rekonsiliasi' : 'Menunggu') }}</x-filament::badge></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        @empty<tbody><tr><td colspan="{{ count($columns) }}" class="gate-empty"><x-heroicon-o-magnifying-glass /><strong>{{ $this->monitorEmptyState()['title'] }}</strong><p>{{ $this->monitorEmptyState()['description'] }}</p><button type="button" wire:click="resetMonitorFilters">Reset pencarian & filter</button></td></tr></tbody>@endforelse
                    </table></div>
                    <div class="gate-mobile-list">
                        @forelse($rows as $order)
                            @php($summary = $this->monitorSummary($order))
                            <button type="button" class="gate-shipment-card {{ $summary['complete'] ? 'is-complete' : 'is-waiting' }}" wire:key="gate-card-{{ $order->id }}" data-gate-card="{{ $order->id }}" wire:click="openMonitorOrder({{ $order->id }})" aria-label="Detail pengiriman {{ $order->no }}">
                                <span class="gate-card-top">
                                    <span class="gate-card-vehicle"><span class="gate-card-vehicle-icon"><x-heroicon-o-truck /></span><strong>{{ $order->no_kendaraan ?: 'Belum diisi' }}</strong></span>
                                    <span class="gate-card-status">{{ $summary['label'] }}</span>
                                </span>
                                <span class="gate-card-facts">
                                    <span class="gate-card-fact"><span class="gate-card-label">Pelanggan</span><span class="gate-card-value"><x-table-value :value="$order->customer?->nama" /></span></span>
                                    <span class="gate-card-fact gate-card-destination"><span class="gate-card-label">Tujuan</span><span class="gate-card-value">{{ $order->tujuan ?: 'Tujuan belum diisi' }}</span></span>
                                </span>
                                <span class="gate-card-meta">
                                    <span class="gate-card-order">{{ $order->no }}</span>
                                    <span class="gate-card-time" title="{{ $summary['time'] ? $summary['time']->timezone('Asia/Jakarta')->format('d/m/Y H:i:s').' WIB' : 'Tanggal outbound' }}"><x-heroicon-o-clock />{{ $summary['time'] ? $summary['time']->timezone('Asia/Jakarta')->translatedFormat('d M').' · '.$summary['time']->timezone('Asia/Jakarta')->format('H:i') : ($order->tanggal?->translatedFormat('d M') ?? '-').' · Proses' }}</span>
                                </span>
                                <span class="gate-card-footer">
                                    <span class="gate-card-progress"><span class="gate-card-load-label"><span>Pemuatan</span><strong>{{ $summary['loaded'] }}/{{ $summary['total'] }} cage dimuat</strong></span><span class="gate-card-load-track" role="progressbar" aria-label="Cage dimuat" aria-valuemin="0" aria-valuemax="{{ $summary['total'] }}" aria-valuenow="{{ $summary['loaded'] }}"><span style="width:{{ $summary['total'] ? $summary['loaded'] / $summary['total'] * 100 : 0 }}%"></span></span></span>
                                    <span class="gate-card-open"><x-heroicon-o-chevron-right /></span>
                                </span>
                            </button>
                        @empty<div class="gate-empty"><x-heroicon-o-magnifying-glass /><strong>{{ $this->monitorEmptyState()['title'] }}</strong><p>{{ $this->monitorEmptyState()['description'] }}</p><button type="button" wire:click="resetMonitorFilters">Reset pencarian & filter</button></div>@endforelse
                    </div>
                    <div class="gate-list-footer"><div>Menampilkan {{ $rows->count() }} dari {{ $rows->total() }} pengiriman</div></div>
                    @if($rows->hasPages())<div class="gate-pagination">{{ $rows->links() }}</div>@endif
                </div></div>
            </section>
        </div>
        <x-filament::modal id="gate-monitor-detail" width="3xl" class="gate-monitor-dialog" sticky-header sticky-footer><x-slot name="heading">Detail pengiriman</x-slot>
            @if($order = $this->monitorOrder)
                @php($summary = $this->monitorSummary($order))
                <div class="gate-order-detail"><div class="gate-detail-title"><h2>{{ $order->no_kendaraan ?: 'Kendaraan belum diisi' }}</h2><x-filament::badge :color="$summary['complete'] ? 'success' : 'warning'">{{ $summary['label'] }}</x-filament::badge></div><p>{{ $order->no }} · {{ $order->tanggal?->format('d/m/Y') }}</p>
                <dl class="gate-detail-context"><div><dt>Pelanggan</dt><dd><x-table-value :value="$order->customer?->nama" /></dd></div><div><dt>Tujuan pengiriman</dt><dd><x-table-value :value="$order->tujuan" /></dd></div><div><dt>Kendaraan</dt><dd>{{ $order->no_kendaraan ?: 'Belum diisi' }}</dd></div><div><dt>{{ $summary['complete'] ? 'Selesai dimuat' : 'Pemuatan terakhir' }}</dt><dd>{{ $summary['time']?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') ?? 'Belum tercatat' }}{{ $summary['time'] ? ' WIB' : '' }}</dd></div></dl>
                <section class="gate-detail-progress"><strong>Progres pemuatan <span>{{ $summary['loaded'] }} dari {{ $summary['total'] }} cage</span></strong><span class="gate-load-track"><span class="{{ $summary['complete'] ? 'is-complete' : '' }}" style="width:{{ $summary['total'] ? $summary['loaded'] / $summary['total'] * 100 : 0 }}%"></span></span><p>{{ $summary['legacy'] ? 'Transaksi lama memerlukan rekonsiliasi Admin.' : ($summary['complete'] ? 'Seluruh cage pada order ini sudah selesai dimuat.' : 'Pengiriman masih menunggu penyelesaian pemuatan dan pemenuhan order.') }}</p></section>
                <h3>Rincian cage & barang</h3><div class="gate-cargo-list">@foreach($order->picks as $pick)<article class="gate-cargo-row" wire:key="gate-detail-pick-{{ $pick->id }}"><div><strong><x-table-value :value="$pick->cage?->cage_id" /></strong><small>{{ $pick->cage?->product?->kode }} · {{ $pick->cage?->product?->deskripsi }}</small></div><div><span>@if($pick->gateout_at && $pick->actualQuantity() === null)<x-table-empty />@else{{ $pick->gateout_at ? $pick->actualQuantity() : $pick->plannedQuantity() }} {{ $pick->quantityUnit() }}@endif</span><small>{{ $pick->gateout_at ? 'Aktual dimuat' : 'Jumlah rencana' }}</small></div><div><small>Petugas</small><span><x-table-value :value="$pick->gateout_at ? ($pick->gateoutBy?->name ?: $pick->pickedBy?->name) : null" /></span></div><span class="gate-cargo-status {{ $pick->gateout_at ? 'is-complete' : '' }}">{{ $pick->gateout_at ? 'Sudah dimuat' : ($pick->picked_at ? 'Perlu rekonsiliasi' : 'Menunggu') }}</span></article>@endforeach</div>
                <p class="gate-detail-notice">Pemuatan dicatat Forklift di loading dock. Gate hanya memantau.</p></div>
            @else<p>Pengiriman tidak lagi tersedia. Perbarui daftar pengiriman.</p>@endif
        </x-filament::modal>
    </div>
</x-filament-panels::page>
