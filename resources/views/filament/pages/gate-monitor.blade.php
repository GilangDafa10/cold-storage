<x-filament-panels::page>
    <div class="wms-gate-workspace wms-gate-monitor wms-outbound-stack" wire:poll.15s x-data="{profileOpen:false, online:navigator.onLine}" @offline.window="online=false" @online.window="online=true">
        <header class="wms-gate-header">
            <div class="wms-gate-brand"><img src="{{ asset('images/logo-pt-kent-128.webp') }}" width="42" height="42" alt="PT Kent"><div><strong>PT Kent Cold Storage</strong><small>Gate / Security</small></div></div>
            <button type="button" class="wms-gate-profile-toggle" @click="profileOpen=!profileOpen" aria-label="Profil petugas"><x-heroicon-o-user-circle /></button>
            <section class="wms-gate-profile" x-show="profileOpen" x-cloak @click.outside="profileOpen=false"><strong>{{ auth()->user()->name }}</strong><small>Gate / Security</small><form method="POST" action="{{ route('filament.admin.auth.logout') }}">@csrf<button type="submit">Keluar akun</button></form></section>
        </header>
        <div class="wms-gate-status" x-show="!online" x-cloak role="status">Offline · Data pantauan belum diperbarui.</div>
        <div class="wms-gate-mobile-heading"><h1>Pantauan Keluar</h1><p>Pengeluaran dikonfirmasi Forklift di loading dock. Data diperbarui setiap 15 detik.</p></div>
        <nav class="wms-gate-monitor-tabs" aria-label="Status pengeluaran">
            <button type="button" wire:click="setMonitorStage('waiting')" @class(['is-active' => $monitorStage==='waiting'])>Siap dimuat <b>{{ $this->monitorCounts['waiting'] }}</b></button>
            <button type="button" wire:click="setMonitorStage('out')" @class(['is-active' => $monitorStage==='out'])>Sudah keluar <b>{{ $this->monitorCounts['out'] }}</b></button>
            @if($this->monitorCounts['legacy'])<button type="button" wire:click="setMonitorStage('legacy')" @class(['is-active' => $monitorStage==='legacy'])>Transaksi lama <b>{{ $this->monitorCounts['legacy'] }}</b></button>@endif
        </nav>
        <label class="wms-gate-monitor-search">Cari cage, SKU, order, atau kendaraan<input type="search" wire:model.live.debounce.400ms="monitorSearch" placeholder="Cari pengeluaran…"></label>
        <div class="wms-gate-monitor-list">
            @forelse($this->monitorRows as $pick)
                <button type="button" wire:key="monitor-{{ $pick->id }}" class="wms-gate-monitor-card" wire:click="openMonitorPick({{ $pick->id }})">
                    <div class="wms-outbound-heading"><strong>{{ $pick->cage?->cage_id }}</strong><x-filament::badge :color="$pick->gateout_at ? 'success' : 'warning'">{{ $pick->gateout_at ? 'Sudah keluar' : ($pick->picked_at ? 'Perlu rekonsiliasi Admin' : 'Siap dimuat') }}</x-filament::badge></div>
                    <p>{{ $pick->outboundOrder?->no }} · {{ $pick->cage?->product?->kode }}</p><p>{{ $pick->cage?->customer?->nama }}</p>
                    <dl><div><dt>Jumlah {{ $pick->gateout_at ? 'keluar' : 'rencana' }}</dt><dd>{{ $pick->gateout_at ? $pick->actualQuantity() : $pick->plannedQuantity() }} {{ $pick->quantityUnit() }}</dd></div><div><dt>Kendaraan</dt><dd>{{ $pick->outboundOrder?->no_kendaraan ?: '—' }}</dd></div>
                    @if($pick->gateout_at)<div><dt>Keluar</dt><dd>{{ $pick->gateout_at->format('d/m/Y H:i:s') }}</dd></div><div><dt>Operator</dt><dd>{{ $pick->gateoutBy?->name ?: '—' }}</dd></div>@else<div><dt>Lokasi asal</dt><dd>{{ $pick->cage?->location?->kode ?: '—' }}</dd></div>@endif</dl>
                </button>
            @empty <p class="wms-outbound-empty">Tidak ada pengeluaran pada daftar ini.</p> @endforelse
        </div>
        {{ $this->monitorRows->links() }}
        <x-filament::modal id="gate-monitor-detail" width="lg"><x-slot name="heading">Detail Pengeluaran</x-slot>
            @if($this->monitorPick)
                @php($pick=$this->monitorPick)
                <h2 class="wms-outbound-cage">{{ $pick->cage?->cage_id }}</h2><dl class="wms-gate-monitor-detail">
                    <div><dt>Outbound</dt><dd>{{ $pick->outboundOrder?->no }}</dd></div><div><dt>Pelanggan</dt><dd>{{ $pick->cage?->customer?->nama }}</dd></div><div><dt>SKU</dt><dd>{{ $pick->cage?->product?->kode }}</dd></div>
                    <div><dt>Jumlah rencana</dt><dd>{{ $pick->plannedQuantity() }} {{ $pick->quantityUnit() }}</dd></div><div><dt>Aktual keluar</dt><dd>{{ $pick->gateout_at ? $pick->actualQuantity().' '.$pick->quantityUnit() : 'Belum tercatat' }}</dd></div>
                    <div><dt>Tujuan</dt><dd>{{ $pick->outboundOrder?->tujuan ?: '—' }}</dd></div><div><dt>Kendaraan</dt><dd>{{ $pick->outboundOrder?->no_kendaraan ?: '—' }}</dd></div><div><dt>Operator</dt><dd>{{ $pick->gateoutBy?->name ?: '—' }}</dd></div><div><dt>Waktu keluar</dt><dd>{{ $pick->gateout_at?->format('d/m/Y H:i:s') ?? 'Belum keluar' }}</dd></div>
                </dl>
                @if($pick->picked_at && !$pick->gateout_at)<p class="wms-outbound-notice">Transaksi lama menunggu rekonsiliasi Admin. Gate hanya memantau.</p>@endif
            @endif
        </x-filament::modal>
    </div>
</x-filament-panels::page>
