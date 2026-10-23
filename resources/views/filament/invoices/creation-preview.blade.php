<div class="kent-invoice-create-preview" data-testid="invoice-creation-preview" aria-live="polite" wire:loading.class="opacity-50" wire:target="mountedActionsData">
    <h3>Pratinjau tagihan</h3>
    @if($preview)
        <p class="kent-invoice-create-context">{{ $preview['customer'] }}<br>{{ $preview['bulan'] }}</p>
        @foreach(array_unique(array_filter([$preview['blocked'], ...$preview['warnings']])) as $notice)
            <p class="kent-invoice-create-notice" role="status">{{ $notice }}</p>
        @endforeach
        @if($preview['lines'])
            <details class="kent-invoice-create-lines"><summary>{{ count($preview['lines']) }} baris tagihan</summary>
                @foreach($preview['lines'] as $line)<div><span>{{ $line['deskripsi'] }}</span><strong>Rp {{ number_format($line['jumlah'], 0, ',', '.') }}</strong></div>@endforeach
            </details>
        @else
            <p class="kent-invoice-create-empty">Tidak ada baris tagihan baru untuk periode ini.</p>
        @endif
        <dl class="kent-invoice-create-totals">
            @foreach(['subtotal' => 'Subtotal', 'dpp' => 'DPP Nilai Lain', 'ppn' => 'PPN', 'total' => 'Total Pratinjau'] as $key => $label)
                <div><dt>{{ $label }}</dt><dd>Rp {{ number_format($preview[$key], 0, ',', '.') }}</dd></div>
            @endforeach
        </dl>
        <small>Pratinjau belum disimpan. Buat Draft menghitung ulang tagihan terbaru.</small>
    @else
        <p class="kent-invoice-create-empty">Pilih pelanggan untuk melihat perkiraan tagihan.</p>
    @endif
</div>
