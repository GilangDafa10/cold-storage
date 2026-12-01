<outbound-read-feedback class="block min-w-0" data-mode="tasks" data-component-id="{{ $this->getId() }}">
<section data-outbound-tasks data-updated-at="{{ now()->toIso8601String() }}" class="wms-dispatch-tasks-panel" aria-label="Tugas Forklift" @if($orderId) wire:poll.15s @endif>
    @if($orderId)
        <p class="wms-dispatch-tasks-note" data-outbound-updated wire:ignore>Diperbarui {{ now()->format('H.i.s') }} WIB</p>
        <div data-outbound-read-error class="wms-outbound-refresh-notice" role="alert" hidden wire:ignore>
            <span>Gagal memperbarui tugas. Data terakhir belum diperbarui.</span>
            <x-filament::button type="button" size="sm" color="gray" data-outbound-retry>Coba lagi</x-filament::button>
        </div>
    @endif
    <div class="wms-dispatch-tasks-heading"><h2>{{ ($inDrawer ?? false) ? 'Tugas Forklift' : '4. Tugas Forklift' }}</h2>@if($this->currentOrder)<x-filament::badge>{{ $this->currentOrder->picks->count() }} tugas</x-filament::badge>@endif</div>
    @if($this->currentOrder)
        @php($order = $this->currentOrder)
        <p class="wms-dispatch-tasks-note">{{ $order->picks->whereNotNull('gateout_at')->count() }} dari {{ $order->picks->count() }} tugas sudah keluar · {{ ucfirst($order->status) }}</p>
        @if($order->picks->isNotEmpty() && $order->picks->whereNull('gateout_at')->isEmpty() && $order->hasRemainingDemand())<p class="wms-outbound-notice">Aktual keluar belum memenuhi permintaan. Periksa jumlah, lalu simpan untuk menyiapkan sisanya.</p>@endif
        <div data-outbound-task-list @class(['wms-dispatch-tasks' => !($inDrawer ?? false), 'grid gap-4' => ($inDrawer ?? false)])>
            @forelse($order->picks as $pick)
                @php($operator = $pick->gateout_at ? $pick->gateoutBy : ($pick->pda_device_id ? $pick->pdaUser : null))
                <article class="wms-dispatch-task" wire:key="dispatch-task-{{ $pick->id }}">
                    <div class="wms-outbound-heading"><strong>{{ $pick->cage?->cage_id }}</strong><x-filament::badge :color="$pick->gateout_at ? 'success' : ($pick->latestIssue && !$pick->latestIssue->resolved_at ? 'danger' : 'warning')">{{ $pick->workflowLabel() }}</x-filament::badge></div>
                    <p>{{ $pick->outboundLine?->product?->kode }} · {{ $pick->source_location_display ?? '-' }}</p>
                    <dl><div><dt>Rencana</dt><dd>{{ $pick->plannedQuantity() }} {{ $pick->quantityUnit() }}@if(!$pick->isWeightOnly() && $pick->net_kg_rencana !== null)<small> · estimasi {{ $pick->net_kg_rencana }} kg</small>@endif</dd></div><div><dt>Aktual keluar</dt><dd><x-table-value :value="$pick->gateout_at && $pick->actualQuantity() !== null ? $pick->actualQuantity().' '.$pick->quantityUnit() : null" />@if($pick->gateout_at && !$pick->isWeightOnly() && $pick->net_kg_rencana !== null)<small> · {{ $pick->net_kg_keluar }} kg</small>@endif</dd></div><div><dt>Waktu keluar</dt><dd>{{ $pick->gateout_at?->format('d/m/Y H:i:s') ?? 'Belum keluar' }}</dd></div><div><dt>Operator</dt><dd><x-table-value :value="$operator?->name" /></dd></div></dl>
                    @if(!$pick->isWeightOnly() && $pick->net_kg_rencana !== null && !$pick->picked_at)<p class="wms-outbound-note">Estimasi dari saldo berat cage. Jika ambil sebagian, timbang ulang sisanya untuk mencatat berat aktual.</p>@endif
                    @if($pick->latestIssue && !$pick->latestIssue->resolved_at)<p class="wms-outbound-error">{{ $pick->latestIssue->reason }}</p>@endif
                    @if($order->dock_finalization && !$pick->gateout_at && !$pick->pda_device_id && !($pick->latestIssue && !$pick->latestIssue->resolved_at) && (!$order->zoned_workflow || $pick->room_prepared_at))
                        <div class="wms-outbound-actions">
                            @if(!$pick->picked_at && ($pick->isWeightOnly() ? (float)$pick->cage->net_kg > .01 : $pick->cage->jumlah_dus_sisa > 1))
                                <x-filament::button type="button" size="sm" color="gray" outlined wire:click="mountAction('weighPartial', {pick: {{ $pick->id }}})">Timbang sebagian</x-filament::button>
                            @endif
                            @if($pick->admin_weighed_at || (!$pick->picked_at && ($pick->isWeightOnly() ? abs((float)$pick->net_kg_rencana - (float)$pick->cage->net_kg) < .005 : $pick->dus_rencana === $pick->cage->jumlah_dus_sisa)))
                                <x-filament::button type="button" size="sm" wire:click="mountAction('confirmLoading', {pick: {{ $pick->id }}})">Konfirmasi muat</x-filament::button>
                            @endif
                        </div>
                    @endif
                    @if(!$pick->gateout_at)
                        @php($protected = $pick->fifo_buried_required && app(\App\Services\PickOverrideService::class)->requiresBuriedCage($pick))
                        @if($protected && !$pick->room_prepared_at)
                            <p class="wms-outbound-note">{{ $pick->fifo_selection_reason }}</p>
                        @endif
                        <div class="wms-outbound-actions">
                            @if($pick->pda_device_id)
                                @if(auth()->user()->role === \App\UserRole::SUPERVISOR)
                                    <x-filament::button type="button" size="sm" color="gray" outlined wire:click="mountAction('releasePda', {pick: {{ $pick->id }}})">Lepaskan kunci PDA</x-filament::button>
                                @endif
                            @elseif(!$protected || ($pick->latestIssue && !$pick->latestIssue->resolved_at))
                                <x-filament::button type="button" size="sm" color="gray" outlined wire:click="mountAction('handleIssue', {pick: {{ $pick->id }}})">Tangani tugas</x-filament::button>
                            @endif
                        </div>
                    @endif
                </article>
            @empty
                <p class="wms-outbound-empty">Belum ada tugas. Periksa permintaan lalu simpan.</p>
            @endforelse
        </div>
    @else
        <div class="wms-dispatch-allocation-note"><x-filament::icon icon="heroicon-o-list-bullet" /><div><strong>Alokasi otomatis</strong><p>Tugas dan lokasi cage muncul setelah outbound disimpan.</p></div></div>
        <p class="wms-dispatch-tasks-note">Cage dipilih sesuai urutan FIFO/FEFO. Finalisasi muat dilakukan melalui Forklift → Pengambilan.</p>
    @endif
</section>

</outbound-read-feedback>
