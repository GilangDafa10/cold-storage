@if($order)
    <div class="grid gap-4" data-testid="outbound-save-success" role="status">
        <x-filament::section :heading="$order->no" :description="$order->customer?->nama" compact>
            <div class="grid gap-4">
            <dl class="grid grid-cols-2 gap-4">
                <div><dt>Tujuan</dt><dd>{{ $order->tujuan ?: 'Belum diisi' }}</dd></div>
                <div><dt>Kendaraan</dt><dd>{{ $order->no_kendaraan ?: 'Belum diisi' }}</dd></div>
            </dl>
            <ul class="grid gap-2">
                @foreach($order->lines as $line)
                    <li>{{ $line->product?->kode }} · {{ $line->product?->deskripsi }} — {{ number_format($line->qty_diminta, 2, ',', '.') }} {{ $line->uom }}</li>
                @endforeach
            </ul>
            </div>
        </x-filament::section>
        <p>{{ $this->saveMessage }}</p>
        @if($order->dock_finalization && $order->status !== 'selesai')
            <p>Berikutnya: Forklift Kamar menyiapkan cage, Admin menimbang pengambilan sebagian bila ada, lalu Forklift Dock mengonfirmasi pemuatan. Pantau progres pada Tugas Forklift di halaman ini.</p>
        @elseif($order->status === 'selesai')
            <p>Pengeluaran selesai. Surat Jalan tersedia di tab Data.</p>
        @endif
    </div>
@endif
