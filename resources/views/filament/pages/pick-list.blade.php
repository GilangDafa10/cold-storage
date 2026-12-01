<x-filament-panels::page>
    <div class="kent-pick-queue" wire:poll.30s.visible>
        <nav class="kent-pick-tabs" aria-label="Tahap pengambilan">
            @foreach (\App\Filament\Pages\PickList::QUEUE_STAGES as $stage => $label)
                <button type="button" wire:click="setQueueStage('{{ $stage }}')" aria-pressed="{{ $queueStage === $stage ? 'true' : 'false' }}">{{ $label }} <span>{{ $this->queueCounts[$stage] }}</span></button>
            @endforeach
        </nav>
        <section class="kent-pick-list" aria-label="Antrean pick list">
            <div class="kent-pick-filters">
                <label class="kent-pick-search"><x-heroicon-o-magnifying-glass /><span class="sr-only">Cari nomor order atau pelanggan</span><input type="search" wire:model.live.debounce.300ms="orderSearch" placeholder="Cari order atau pelanggan…" /></label>
                <label class="kent-pick-date"><span class="sr-only">Tanggal pengiriman</span><input type="date" wire:model.live="shippingDate" aria-label="Tanggal pengiriman" /></label>
                <x-filament::button color="gray" outlined icon="heroicon-o-arrow-path" wire:click="resetQueueFilters">Reset</x-filament::button>
            </div>
            @error('shippingDate')<p class="text-danger-600" role="alert">{{ $message }}</p>@enderror
            <div class="kent-pick-table-scroll" role="region" aria-label="Daftar pick list" tabindex="0">
            <div class="kent-pick-queue-head" aria-hidden="true"><span>Order</span><span>Pelanggan</span><span>Tujuan</span><span>Cage</span><span>Jumlah</span><span>Progres</span><span>Status</span></div>
            @forelse ($this->queueOrders as $queued)
                <button type="button" class="kent-pick-queue-row" wire:click="selectOrder({{ $queued->id }})" wire:key="queued-order-{{ $queued->id }}" aria-label="Buka {{ $queued->no }}">
                    <span class="kent-pick-order"><strong>{{ $queued->no }}</strong></span>
                    <span class="kent-pick-customer"><x-table-value :value="$queued->customer?->nama" /></span>
                    <span class="kent-pick-destination"><x-table-value :value="$queued->tujuan" /></span>
                    <span class="kent-pick-qty">{{ (int) $queued->cage_count }}</span>
                    <span class="kent-pick-dus">{{ $queued->requested_kg > 0 ? number_format((float) $queued->requested_kg, 2).' kg'.($queued->requested_dus > 0 ? ' + '.(int) $queued->requested_dus.' dus' : '') : (int) $queued->requested_dus.' dus' }}</span>
                    <span class="kent-pick-progress">{{ $queued->picked_count }}/{{ $queued->picks_count }} baris<span class="kent-pick-progress-track"><i style="width: {{ $queued->picks_count ? min(100, $queued->picked_count / $queued->picks_count * 100) : 0 }}%"></i></span></span>
                    <span class="kent-pick-row-status"><span class="kent-pick-stage kent-pick-stage-{{ $queued->queue_stage }}">{{ \App\Filament\Pages\PickList::QUEUE_STAGES[$queued->queue_stage] }}</span></span>
                </button>
            @empty
                <p class="kent-pick-queue-empty">Tidak ada order yang cocok dengan filter ini.</p>
            @endforelse
            </div>
            <div class="kent-pick-pagination"><x-filament::pagination :paginator="$this->queueOrders" /></div>
        </section>
    </div>
    <div x-data="{}" x-init="@if($outboundOrderId) $nextTick(() => $dispatch('open-modal', { id: 'pick-order-detail' })) @endif" x-on:modal-closed.window="if ($event.detail.id === 'pick-order-detail') $wire.selectOrder(null)">
        <x-filament::modal id="pick-order-detail" slide-over width="lg" sticky-header sticky-footer :extra-modal-window-attribute-bag="new \Illuminate\View\ComponentAttributeBag(['class' => 'wms-record-detail-drawer wms-inbound-detail-drawer kent-pick-drawer kent-pick-compact-drawer'])">
            <x-slot name="heading"><span class="kent-pick-drawer-title">{{ $this->outboundOrder?->no ?? 'Pick List' }} @if($selected = $this->selectedQueueOrder)<span class="kent-pick-stage kent-pick-stage-{{ $selected->queue_stage }}">{{ \App\Filament\Pages\PickList::QUEUE_STAGES[$selected->queue_stage] }}</span>@endif</span></x-slot>
            <x-slot name="description">Alokasi pengambilan</x-slot>
            @if($order = $this->outboundOrder)
                <div class="kent-pick-drawer-customer"><x-table-value :value="$order->customer?->nama" /></div>
                <dl class="kent-pick-drawer-summary">
                    <div><dt>Tanggal kirim</dt><dd>{{ $order->tanggal?->format('d M Y') }}</dd></div>
                    <div><dt>Tujuan</dt><dd><x-table-value :value="$order->tujuan" /></dd></div>
                    <div><dt>Alokasi</dt><dd>{{ $this->allocationSummary['kg'] > 0 ? number_format($this->allocationSummary['kg'], 2).' kg'.($this->allocationSummary['dus'] > 0 ? ' + '.$this->allocationSummary['dus'].' dus' : '') : $this->allocationSummary['dus'].' dus' }} · {{ $this->selectedQueueOrder?->cage_count ?? 0 }} cage</dd></div>
                </dl>
                @if($this->fifoWarnings->isNotEmpty())
                    <div class="wms-outbound-notice" role="alert"><strong>Alokasi perlu ditinjau</strong>@foreach($this->fifoWarnings as $line)<p>SKU {{ $line->product?->kode }}: {{ $line->fifo_warning }}</p>@endforeach</div>
                @endif
                @if(($this->selectedQueueOrder?->unallocated_count ?? 0) > 0 && ($this->selectedQueueOrder?->picks_count ?? 0) > 0)<p class="wms-outbound-notice" role="alert">Alokasi belum memenuhi seluruh kebutuhan order. Perbarui alokasi untuk mencari cage tambahan.</p>@endif
                <h3 class="kent-pick-cages-heading">Alokasi cage</h3>
                @forelse($this->getTableRecords() as $pick)
                    <article class="kent-pick-cage" wire:key="drawer-pick-{{ $pick->id }}">
                        <div class="kent-pick-cage-top"><div><strong>{{ $pick->cage?->cage_id ?? 'Cage tidak tersedia' }}</strong><p>{{ $pick->outboundLine?->product?->kode ?? '-' }} · {{ $pick->plannedQuantity() }} {{ $pick->quantityUnit() }} · <b>{{ \App\Support\LocationCode::html($pick->cage?->location?->kode, '-') }}</b></p></div><span class="kent-pick-stage kent-pick-stage-{{ $pick->gateout_at ? 'done' : ($pick->picked_at ? 'picking' : 'ready') }}">{{ $pick->gateout_at ? 'Sudah keluar' : ($pick->picked_at ? 'Siap keluar' : 'Menunggu diambil') }}</span></div>
                        <p class="kent-pick-fifo">FIFO · {{ $pick->fifo_group_label ?? 'Kelompok historis belum tersedia' }}</p>
                        <section class="kent-pick-cage-details" aria-label="Rincian pengambilan"><dl><div><dt>Sisa cage</dt><dd>@if(($balance = $pick->isWeightOnly() ? $pick->cage?->net_kg : $pick->cage?->jumlah_dus_sisa) !== null){{ $balance }} {{ $pick->quantityUnit() }}@else <x-table-empty /> @endif</dd></div><div><dt>Kedaluwarsa</dt><dd><x-table-value :value="$pick->cage?->expiry_date?->format('d/m/Y')" /></dd></div><div><dt>Berat keluar</dt><dd>{{ $pick->net_kg_keluar !== null ? number_format((float) $pick->net_kg_keluar, 2).' kg' : ($pick->isWeightOnly() ? number_format((float) $pick->net_kg_rencana, 2).' kg' : '≈ '.number_format($pick->dus_rencana * (float) $pick->outboundLine?->product?->berat_per_dus, 2).' kg') }}</dd></div></dl><p>{{ $pick->fifo_selection_reason ?? 'Alasan rekomendasi historis belum tersedia.' }}</p>@if($pick->alasan_override)<p>Alasan penggantian: {{ $pick->alasan_override }}</p>@endif</section>
                        @if($pick->cage?->expiry_date?->lt(today()))<p class="wms-outbound-notice" role="alert">Cage sudah expired dan tidak dapat diambil.</p>@endif
                        @if($alternative = $this->expiryAlternatives[$pick->id] ?? null)<p class="wms-outbound-notice">Cage {{ $alternative->cage_id }} expiry lebih dekat ({{ $alternative->expiry_date->format('d/m/Y') }}).</p>@endif
                        @if($pick->latestIssue)<div class="wms-outbound-notice"><strong>Kendala PDA · {{ $pick->latestIssue->resolved_at ? 'Selesai' : 'Menunggu penanganan' }}</strong><p>{{ $pick->latestIssue->reason }}</p></div>@endif
                        @if(!$pick->picked_at)
                            <div class="kent-pick-cage-actions">
                                @if(!$pick->fifo_buried_required || !app(\App\Services\PickOverrideService::class)->requiresBuriedCage($pick))
                                    <button type="button" class="kent-pick-change-cage" wire:click="mountTableAction('override', '{{ $pick->id }}')"><x-heroicon-o-arrows-right-left />Ubah pilihan cage</button>
                                @endif
                                @if($pick->latestIssue && !$pick->latestIssue->resolved_at)
                                    <x-filament::button size="sm" color="gray" outlined wire:click="mountTableAction('resolveIssue', '{{ $pick->id }}')">Selesaikan Kendala</x-filament::button>
                                @endif
                            </div>
                        @endif
                    </article>
                @empty
                    <p class="kent-pick-allocation-empty">Belum ada alokasi. Generate Pick List untuk memilih cage sesuai FIFO.</p>
                @endforelse
                @if($this->getTableRecords() instanceof \Illuminate\Contracts\Pagination\Paginator && $this->getTableRecords()->hasPages())<x-filament::pagination :paginator="$this->getTableRecords()" />@endif
            @endif
            <div @class(['kent-pick-actions-table', 'wms-pick-table-single-page' => !($this->getTableRecords() instanceof \Illuminate\Contracts\Pagination\Paginator && $this->getTableRecords()->hasPages())])><x-filament-actions::modals /></div>
            <x-slot name="footer"><div class="fi-modal-footer-actions">@if($this->selectedQueueOrder && $this->selectedQueueOrder->queue_stage !== 'done')<x-filament::button wire:click="generate" wire:loading.attr="disabled" wire:target="generate" icon="heroicon-o-bolt">{{ $this->selectedQueueOrder->queue_stage === 'allocate' ? 'Generate Pick List' : 'Perbarui Alokasi' }}</x-filament::button>@endif</div></x-slot>
        </x-filament::modal>
    </div>
</x-filament-panels::page>
