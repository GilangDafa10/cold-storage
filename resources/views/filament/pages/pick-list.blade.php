<x-filament-panels::page>
    <div class="wms-outbound-stack">
        @if ($order = $this->outboundOrder)
            <section class="wms-workspace-panel" aria-label="Ringkasan outbound order">
                <div class="wms-outbound-heading">
                    <div>
                        <p class="wms-outbound-eyebrow">Outbound order</p>
                        <h2 class="wms-outbound-title">{{ $order->no }}</h2>
                        <p class="wms-outbound-note">{{ $order->customer->nama }}</p>
                    </div>
                    <div class="wms-outbound-actions">
                        <x-filament::button wire:click="generate" wire:loading.attr="disabled" wire:target="generate" icon="heroicon-o-bolt">Generate Pick List</x-filament::button>
                        <x-filament::button wire:click="selectOrder(null)" color="gray" outlined>Ganti Order</x-filament::button>
                    </div>
                </div>
                <dl class="wms-outbound-meta">
                    <div><dt>Tanggal pengiriman</dt><dd>{{ $order->tanggal->format('d/m/Y') }}</dd></div>
                    <div><dt>Tujuan</dt><dd>{{ $order->tujuan ?: 'Belum diisi' }}</dd></div>
                    <div><dt>No. kendaraan</dt><dd>{{ $order->no_kendaraan ?: 'Belum diisi' }}</dd></div>
                    <div><dt>Status order</dt><dd>{{ ucfirst($order->status) }}</dd></div>
                </dl>
            </section>
            @php($summary = $this->allocationSummary)
            <dl class="wms-outbound-stats" aria-label="Ringkasan alokasi seluruh order">
                <div class="wms-outbound-stat"><dt>Dus rencana</dt><dd>{{ number_format($summary['dus']) }}</dd></div>
                <div class="wms-outbound-stat"><dt>Baris menunggu diambil</dt><dd>{{ $summary['pending'] }}</dd></div>
                <div class="wms-outbound-stat"><dt>Baris siap keluar</dt><dd>{{ $summary['ready'] }}</dd></div>
                <div class="wms-outbound-stat"><dt>Baris sudah keluar</dt><dd>{{ $summary['out'] }}</dd></div>
            </dl>
            @if ($this->fifoWarnings->isNotEmpty())
                <section class="wms-outbound-notice" role="alert" aria-label="Peringatan alokasi">
                    <h2 class="wms-outbound-title">Alokasi perlu ditinjau</h2>
                    @foreach ($this->fifoWarnings as $line)
                        <p><strong>SKU {{ $line->product->kode }}:</strong> {{ $line->fifo_warning }}</p>
                    @endforeach
                </section>
            @endif
            <div>
                <h2 class="wms-outbound-title">Alokasi pengambilan</h2>
                <p class="wms-outbound-note">Periksa lokasi, jumlah, dan kedaluwarsa. Penggantian cage wajib disertai alasan; stok kedaluwarsa tetap tidak dapat dipilih.</p>
            </div>
            <div class="wms-pick-mobile">
                @forelse ($this->getTableRecords() as $pick)
                    <article class="wms-pick-card" wire:key="mobile-pick-{{ $pick->id }}" aria-label="Cage {{ $pick->cage->cage_id }}">
                        <div class="wms-pick-card-header">
                            <div>
                                <a class="wms-pick-card-code font-mono" href="{{ \App\Filament\Resources\CageResource::getUrl('view', ['record' => $pick->cage]) }}" target="_blank" rel="noopener">{{ $pick->cage->cage_id }}</a>
                                <div class="text-sm wms-operational-code">SKU {{ $pick->outboundLine->product->kode }}</div>
                            </div>
                            <div class="wms-pick-card-qty"><strong>{{ $pick->dus_rencana }} dus</strong><span class="text-sm text-gray-600">Rencana pengambilan</span></div>
                        </div>
                        <dl class="wms-pick-card-detail">
                            <div><dt>Lokasi · sisa cage</dt><dd>{{ $pick->cage->location?->kode ?? 'Belum tersedia' }} · {{ $pick->cage->jumlah_dus_sisa }} dus</dd></div>
                            <div><dt>Kelompok FIFO</dt><dd class="wms-pick-group">{{ $pick->fifo_group_label ?? 'Kelompok historis belum tersedia' }}</dd></div>
                            <div><dt>Alasan rekomendasi</dt><dd>{{ $pick->fifo_selection_reason ?? 'Alasan pemilihan asli belum tersedia untuk data lama.' }}</dd></div>
                            <div><dt>Kedaluwarsa · berat keluar</dt><dd @if ($pick->cage->expiry_date?->lt(today())) style="color: rgb(var(--danger-700));" @endif>{{ $pick->cage->expiry_date?->lt(today()) ? 'Sudah expired · ' : '' }}{{ $pick->cage->expiry_date?->format('d/m/Y') ?? 'Tidak diisi' }} · {{ $pick->net_kg_keluar !== null ? number_format((float) $pick->net_kg_keluar, 2).' kg' : '≈ '.number_format($pick->dus_rencana * (float) $pick->outboundLine->product->berat_per_dus, 2).' kg' }}</dd></div>
                        </dl>
                        @php($expiryAlternative = $this->expiryAlternatives[$pick->id] ?? null)
                        @if ($expiryAlternative)
                            <p class="text-sm" style="margin-bottom: 0.75rem; color: rgb(var(--warning-800));">Cage {{ $expiryAlternative->cage_id }} kedaluwarsa lebih dekat ({{ $expiryAlternative->expiry_date->format('d/m/Y') }}).</p>
                        @endif
                        @if ($pick->picked_at === null)
                            @if($pick->latestIssue)
                                <div class="wms-outbound-notice"><strong>Kendala PDA · {{ $pick->latestIssue->resolved_at ? 'Selesai' : 'Menunggu penanganan' }}</strong><p>{{ $pick->latestIssue->reason }}</p><p>{{ $pick->latestIssue->reporter?->name ?? 'Operator' }} · {{ $pick->latestIssue->occurred_at->format('d/m/Y H:i') }}</p></div>
                                @unless($pick->latestIssue->resolved_at)
                                    <x-filament::button class="wms-pick-card-action" color="gray" outlined wire:click="mountTableAction('resolveIssue', '{{ $pick->id }}')">Selesaikan Kendala</x-filament::button>
                                @endunless
                            @endif
                            <x-filament::button class="wms-pick-card-action" color="gray" outlined icon="heroicon-o-arrow-path" wire:click="mountTableAction('override', '{{ $pick->id }}')">Ganti Cage</x-filament::button>
                        @else
                            <span class="wms-outbound-success"><x-heroicon-o-check-circle />{{ $pick->gateout_at ? 'Sudah keluar gudang' : 'Pengambilan dikonfirmasi' }}</span>
                        @endif
                    </article>
                @empty
                    <p class="text-sm text-gray-600">Belum ada cage pada pick list order ini.</p>
                @endforelse
            </div>
            <div @class([
                'wms-pick-table',
                'wms-pick-table-single-page' => ! ($this->getTableRecords() instanceof \Illuminate\Contracts\Pagination\Paginator && $this->getTableRecords()->hasPages()),
            ])>{{ $this->table }}</div>
        @else
            <section class="wms-workspace-panel wms-outbound-stack">
                <div>
                    <h2 class="wms-outbound-title">Pilih outbound order</h2>
                    <p class="wms-outbound-note">Cari order aktif untuk meninjau atau membuat alokasi cage.</p>
                </div>
                <div class="wms-outbound-search">
                    <label for="outbound-order-search" class="wms-workspace-label">Nomor order atau pelanggan</label>
                    <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass">
                        <x-filament::input id="outbound-order-search" type="search" wire:model.live.debounce.300ms="orderSearch" placeholder="Cari nomor order atau nama pelanggan..." autocomplete="off" />
                    </x-filament::input.wrapper>
                    @if (trim($orderSearch) !== '')
                        <div class="wms-outbound-search-results" aria-label="Hasil pencarian order" aria-live="polite">
                            @forelse ($this->searchResults as $result)
                                <button type="button" class="wms-outbound-search-result" wire:click="selectOrder({{ $result->id }})" wire:key="pick-list-order-{{ $result->id }}">
                                    <strong>{{ $result->no }}</strong><span>{{ $result->customer->nama }}</span>
                                </button>
                            @empty
                                <p class="wms-outbound-note">Tidak ada Outbound Order yang cocok.</p>
                            @endforelse
                        </div>
                    @endif
                </div>
                <div class="wms-outbound-empty">
                    <x-heroicon-o-clipboard-document-list />
                    <p class="wms-outbound-title">Mulai dari order pengiriman</p>
                    <p class="wms-outbound-note">Ketik nomor order atau nama pelanggan untuk cari Outbound Order-nya.</p>
                </div>
            </section>
        @endif
    </div>
</x-filament-panels::page>
