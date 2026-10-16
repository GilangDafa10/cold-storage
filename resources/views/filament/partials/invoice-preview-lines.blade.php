{{-- Both layouts display the same dry-run results from the existing billing engine. --}}
<div class="wms-invoice-mobile">
    @foreach ($lines as $line)
        <article class="wms-invoice-line-card">
            <h3>{{ $line['deskripsi'] }}</h3>
            <dl><div><dt>Qty</dt><dd>{{ number_format($line['qty'], 2, ',', '.') }} {{ $line['satuan'] }}</dd></div><div><dt>Tarif</dt><dd>Rp {{ number_format($line['tarif'], 0, ',', '.') }}</dd></div><div><dt>Jumlah</dt><dd>Rp {{ number_format($line['jumlah'], 0, ',', '.') }}</dd></div></dl>
        </article>
    @endforeach
</div>
<div class="wms-invoice-desktop wms-workspace-scroll">
    <x-table-row-details>
<table class="wms-workspace-table"><caption class="sr-only">Rincian baris tagihan yang dipratinjau</caption><thead><tr><th scope="col">Deskripsi</th><th scope="col" class="wms-number">Qty</th><th scope="col">Satuan</th><th scope="col" class="wms-number">Tarif</th><th scope="col" class="wms-number">Jumlah</th></tr></thead><tbody>
        @foreach ($lines as $line)
            <tr tabindex="0" data-detail-row="true" aria-label="Lihat detail baris"><td>{{ $line['deskripsi'] }}</td><td class="wms-number">{{ number_format($line['qty'], 2, ',', '.') }}</td><td>{{ $line['satuan'] }}</td><td class="wms-number">Rp {{ number_format($line['tarif'], 0, ',', '.') }}</td><td class="wms-number">Rp {{ number_format($line['jumlah'], 0, ',', '.') }}</td></tr>
        @endforeach
    </tbody></table>
</x-table-row-details>
</div>
