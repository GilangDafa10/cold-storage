<dl class="kent-invoice-quick-totals" aria-live="polite">
    @foreach(['subtotal' => 'Subtotal', 'diskon' => 'Diskon', 'ppn' => 'PPN', 'total' => 'Total'] as $key => $label)
        <div><dt>{{ $label }}</dt><dd>Rp {{ number_format($amounts[$key], 0, ',', '.') }}</dd></div>
    @endforeach
</dl>
