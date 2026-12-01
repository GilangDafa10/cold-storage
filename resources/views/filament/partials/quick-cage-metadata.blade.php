<dl class="quick-meta">
    @foreach (['customer' => 'Customer', 'sku' => 'SKU', 'lot' => 'Lot', 'origin' => 'Lokasi asal'] as $key => $label)
        <div><dt>{{ $label }}</dt><dd><x-table-value :value="$scannedCage[$key] ?? null" /></dd></div>
    @endforeach
</dl>
