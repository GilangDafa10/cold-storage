<div class="wms-invoice-creation-preview" data-testid="invoice-creation-preview">
    @if($preview)
        <header class="wms-invoice-preview-context">
            <div><span>Pelanggan</span><strong>{{ $preview['customer'] }}</strong></div>
            <div><span>Bulan tagihan</span><strong>{{ $preview['bulan'] }}</strong></div>
        </header>
        @if($preview['blocked'])
            <p class="wms-invoice-notice" role="alert">{{ $preview['blocked'] }}</p>
        @endif
        @foreach(array_unique($preview['warnings']) as $warning)
            @if($warning !== $preview['blocked'])<p class="wms-invoice-notice">{{ $warning }}</p>@endif
        @endforeach
        @if($preview['lines'])
            @include('filament.partials.invoice-preview-lines', ['lines' => $preview['lines']])
        @else
            <p class="wms-invoice-note">Tidak ada baris tagihan baru untuk periode ini.</p>
        @endif
        <dl class="wms-invoice-totals">
            @foreach(['subtotal' => 'Subtotal', 'dpp' => 'DPP Nilai Lain', 'ppn' => 'PPN', 'total' => 'Total Pratinjau'] as $key => $label)
                <div><dt>{{ $label }}</dt><dd>Rp {{ number_format($preview[$key], 0, ',', '.') }}</dd></div>
            @endforeach
        </dl>
        <p class="wms-invoice-note">Pratinjau belum disimpan. Generate Draft menghitung ulang tagihan berdasarkan data terbaru.</p>
    @else
        <p class="wms-invoice-note">Pilih pelanggan dan bulan tagihan pada langkah sebelumnya.</p>
    @endif
</div>
