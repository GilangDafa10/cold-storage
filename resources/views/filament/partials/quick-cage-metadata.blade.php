<dl class="quick-meta">
    @foreach (['customer' => 'Customer', 'sku' => 'SKU', 'lot' => 'Lot', 'origin' => 'Lokasi asal'] as $key => $label)
        <div><dt>{{ $label }}</dt><dd>{{ $scannedCage[$key] ?? '—' }}</dd></div>
    @endforeach
</dl>
