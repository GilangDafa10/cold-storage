@php($order = $getRecord()->loadMissing(['customer', 'lines.product']))
<div class="kent-outbound-detail">
    <div class="kent-outbound-summary">
        <strong><x-table-value :value="$order->customer?->nama" /></strong>
        <x-filament::badge :color="match($order->status) { 'selesai' => 'success', 'proses' => 'warning', default => 'gray' }">{{ ucfirst($order->status) }}</x-filament::badge>
    </div>
    <dl class="kent-outbound-meta">
        <div><dt>Tanggal</dt><dd>{{ $order->tanggal?->format('d/m/Y') }}</dd></div>
        <div><dt>No. Kendaraan</dt><dd><x-table-value :value="$order->no_kendaraan" /></dd></div>
        <div><dt>Tujuan</dt><dd><x-table-value :value="$order->tujuan" /></dd></div>
        <div><dt>Layanan tambahan</dt><dd>Plug In {{ $order->plugin_jam ?? 0 }} jam · Overtime {{ $order->overtime_jam ?? 0 }} jam</dd></div>
    </dl>
    <section class="kent-outbound-products" aria-label="Produk yang dipesan">
        <h3>Produk yang dipesan</h3>
        @foreach ($order->lines as $line)
            <div><span><strong><x-table-value :value="$line->product?->kode" /></strong><small>{{ $line->product?->deskripsi }}</small></span><strong>{{ number_format((float)$line->qty_diminta, 2, ',', '.') }} {{ $line->uom }}</strong></div>
        @endforeach
    </section>
</div>
