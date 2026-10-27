<x-filament-panels::page>
    <x-outbound-tabs active="work" />
    <div class="wms-outbound-work wms-outbound-stack">
        <div class="wms-workspace-panel wms-outbound-heading"><div><h2 class="wms-outbound-title">{{ $this->currentOrder?->no ?? 'Outbound baru' }}</h2><p class="wms-outbound-note">Pilih pelanggan dan barang, lalu simpan. Tugas disiapkan otomatis.</p></div>@if($orderId)<x-filament::button color="gray" outlined wire:click="newOrder">Outbound baru</x-filament::button>@endif</div>
        @if($this->currentOrder && !$this->currentOrder->dock_finalization && $this->currentOrder->hasConfirmedPicks())
            <p class="wms-outbound-notice">Transaksi ini menggunakan alur lama. Pengambilan yang sudah tercatat tetap dipertahankan. <a href="{{ \App\Filament\Pages\ScanGateOut::getUrl() }}" wire:navigate>Rekonsiliasi keluar melalui Admin →</a></p>
        @endif
        <form wire:submit="save" class="wms-outbound-stack">
            {{ $this->form }}
            @if($errors->any())
                <div class="wms-outbound-notice" role="alert" data-testid="outbound-save-errors">
                    <strong>Outbound belum tersimpan</strong>
                    @foreach(array_unique($errors->all()) as $error)<p>{{ $error }}</p>@endforeach
                </div>
            @endif
            @if($saveMessage)<p class="wms-dispatch-success" role="status" data-testid="outbound-save-success">{{ $saveMessage }}</p>@endif
            <div class="wms-dispatch-save"><span>Stok tetap tersimpan sampai Forklift memfinalisasi muat.</span><x-filament::button type="submit" wire:loading.attr="disabled" wire:target="save">{{ $this->currentOrder && (!$this->currentOrder->dock_finalization || $this->currentOrder->status === 'selesai') ? 'Simpan Detail Pengiriman' : ($this->currentOrder?->hasConfirmedPicks() ? 'Simpan & Siapkan Sisa Permintaan' : 'Simpan Outbound') }}</x-filament::button></div>
        </form>
        @if($this->currentOrder)
            @php($order=$this->currentOrder)
            <section class="wms-workspace-panel wms-outbound-stack" wire:poll.15s>
                <div class="wms-outbound-heading"><div><h2 class="wms-outbound-title">Tugas Forklift</h2><p class="wms-outbound-note">{{ $order->picks->whereNotNull('gateout_at')->count() }} dari {{ $order->picks->count() }} tugas sudah keluar · {{ ucfirst($order->status) }}</p></div><a class="wms-dispatch-document" href="{{ route('outbound-orders.delivery-note',$order) }}" target="_blank">{{ $order->picks->whereNotNull('gateout_at')->isEmpty() ? 'Pratinjau Surat Jalan' : 'Cetak Surat Jalan' }} ↗</a></div>
                @if($order->picks->isNotEmpty() && $order->picks->whereNull('gateout_at')->isEmpty() && $order->hasRemainingDemand())<p class="wms-outbound-notice">Aktual keluar belum memenuhi permintaan. Periksa jumlah, lalu simpan untuk menyiapkan sisanya.</p>@endif
                <div class="wms-dispatch-tasks">
                @forelse($order->picks as $pick)
                    <article class="wms-dispatch-task" wire:key="dispatch-task-{{ $pick->id }}">
                        <div class="wms-outbound-heading"><strong>{{ $pick->cage?->cage_id }}</strong><x-filament::badge :color="$pick->gateout_at ? 'success' : ($pick->latestIssue && !$pick->latestIssue->resolved_at ? 'danger' : 'warning')">{{ $pick->gateout_at ? 'Sudah keluar' : ($pick->picked_at ? 'Perlu rekonsiliasi Admin' : ($pick->latestIssue && !$pick->latestIssue->resolved_at ? 'Kendala' : ($pick->pda_device_id ? 'Disiapkan di PDA' : 'Siap dimuat'))) }}</x-filament::badge></div>
                        <p>{{ $pick->outboundLine?->product?->kode }} · {{ $pick->cage?->location?->kode ?? '—' }}</p><dl><div><dt>Rencana</dt><dd>{{ $pick->plannedQuantity() }} {{ $pick->quantityUnit() }}@if(!$pick->isWeightOnly() && $pick->net_kg_rencana !== null)<small> · estimasi {{ $pick->net_kg_rencana }} kg</small>@endif</dd></div><div><dt>Aktual keluar</dt><dd>{{ $pick->gateout_at ? $pick->actualQuantity().' '.$pick->quantityUnit() : '—' }}@if($pick->gateout_at && !$pick->isWeightOnly() && $pick->net_kg_rencana !== null)<small> · {{ $pick->net_kg_keluar }} kg</small>@endif</dd></div><div><dt>Waktu keluar</dt><dd>{{ $pick->gateout_at?->format('d/m/Y H:i:s') ?? 'Belum keluar' }}</dd></div><div><dt>Operator</dt><dd>{{ $pick->gateoutBy?->name ?: '—' }}</dd></div></dl>
                        @if(!$pick->isWeightOnly() && $pick->net_kg_rencana !== null && !$pick->picked_at)<p class="wms-outbound-note">Estimasi dari saldo berat cage. Jika ambil sebagian, timbang ulang sisanya untuk mencatat berat aktual.</p>@endif
                        @if($pick->latestIssue && !$pick->latestIssue->resolved_at)<p class="wms-outbound-error">{{ $pick->latestIssue->reason }}</p>@endif
                        @if(!$pick->picked_at)<div class="wms-outbound-actions">@if(!$pick->pda_device_id)<x-filament::button size="sm" color="gray" outlined wire:click="mountAction('handleIssue', {pick: {{ $pick->id }}})">Tangani tugas</x-filament::button>@elseif(auth()->user()->role===\App\UserRole::SUPERVISOR)<x-filament::button size="sm" color="gray" outlined wire:click="mountAction('releasePda', {pick: {{ $pick->id }}})">Lepaskan kunci PDA</x-filament::button>@endif</div>@endif
                    </article>
                @empty<p class="wms-outbound-empty">Belum ada tugas. Periksa permintaan lalu simpan.</p>@endforelse
                </div>
            </section>
        @endif
    </div>
    <x-filament-actions::modals />
</x-filament-panels::page>
