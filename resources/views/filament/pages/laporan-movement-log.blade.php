<x-filament-panels::page>
    <x-laporan-tabs active="movement-log" />
    @include('filament.partials.report-context')
    {{ $this->table }}
    @if($this->locationMoves)
        <x-filament::section heading="Riwayat Pindah Lokasi">
            <div class="wms-operational-moves">
                @forelse($this->locationMoves as $move)
                    <article><strong>{{ $move->fromLocation?->kode ?? '—' }} → {{ $move->toLocation?->kode ?? '—' }}</strong><p>Level {{ $move->from_position ?? '—' }} → {{ $move->to_position ?? '—' }} · {{ $move->created_at->format('d/m/Y H:i:s') }} · {{ $move->user?->name ?? 'Petugas tidak tercatat' }}</p><p>{{ $move->reason }}</p></article>
                @empty<p>Belum ada perpindahan lokasi pada siklus cage ini.</p>@endforelse
            </div>
            {{ $this->locationMoves->links() }}
        </x-filament::section>
    @endif
    <p class="wms-report-note">{{ $this->reportPeriodNote() }} Satu baris mewakili transaksi stok masuk atau keluar yang tercatat. Gunakan filter tanggal, pelanggan, produk, cage, atau tipe.</p>
</x-filament-panels::page>
