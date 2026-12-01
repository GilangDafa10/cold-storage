@php($record = $getRecord())
<div class="kent-order-summary">
    <span class="kent-order-customer-label">Pelanggan</span>
    <h2><x-table-value :value="$record->customer?->nama" /></h2>
    <div class="kent-order-facts">
        <div><span>Tanggal masuk</span><strong>{{ $record->tanggal->format('d M Y') }}</strong></div>
        <div><span>Jumlah cage</span><strong>{{ $record->cages()->count() }} cage</strong></div>
        <div><span>Estimasi jumlah</span><strong><x-table-value :value="$record->estimasi_jumlah" /></strong></div>
    </div>
</div>
