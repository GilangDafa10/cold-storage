<dl class="kent-invoice-quick-totals" aria-live="polite">
    @foreach(['subtotal' => 'Subtotal', 'diskon' => 'Diskon', 'ppn' => 'PPN', 'total' => 'Total'] as $key => $label)
        <div><dt>{{ $label }}</dt><dd>Rp {{ number_format($amounts[$key], 0, ',', '.') }}</dd></div>
    @endforeach
    @if ($invoice->pph23Information($amounts['subtotal'], $amounts['diskon']) !== null)
        <div><dt>Informasi PPh 23 ({{ number_format($invoice->pph23_rate, 2, ',', '.') }}%) — tidak mengurangi total</dt><dd>Rp {{ number_format($invoice->pph23Information($amounts['subtotal'], $amounts['diskon']), 0, ',', '.') }}</dd></div>
    @endif
</dl>
