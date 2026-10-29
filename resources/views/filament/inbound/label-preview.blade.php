@php($preview = $this->labelPreview)
<aside class="wms-intake-preview" aria-label="Preview label dan simpan" data-testid="inbound-label-preview">
    <div class="wms-intake-preview-heading"><h2>Preview label</h2><span>Pratinjau</span></div>
    <div class="wms-intake-label" x-data="{
        number(value) { return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(Number(value)); },
        net() { const gross = $wire.data.gross_kg; const tare = $wire.data.tare_kg ?? @js($preview['tare']); return gross !== null && gross !== '' && tare !== null && Number(gross) > Number(tare) ? this.number(Number(gross) - Number(tare)) + ' kg' : '—'; }
    }">
        <p class="wms-intake-label-brand">{{ config('print.company.name') }}</p>
        <h3>{{ $preview['cage'] ?? 'Scan kode cage' }}</h3>
        <p class="wms-intake-label-customer">{{ $preview['customer'] ?? 'Pilih customer' }}</p>
        <p>{{ $preview['product'] ?? 'Pilih SKU / produk' }}</p>
        @if($preview['barcode'])<img class="wms-intake-barcode" src="{{ $preview['barcode'] }}" alt="Barcode {{ $preview['cage'] }}">@else<div class="wms-intake-barcode-placeholder">Barcode muncul setelah cage dikenali</div>@endif
        <dl>
            <div><dt>Berat bersih</dt><dd x-text="net()">—</dd></div>
            <div><dt>Jumlah dus</dt><dd x-text="$wire.data.jumlah_dus ? number($wire.data.jumlah_dus) + ' dus' : 'Tanpa dus'">{{ $this->data['jumlah_dus'] ?? 'Tanpa dus' }}</dd></div>
            <div><dt>Nomor lot</dt><dd x-text="$wire.data.lot_no || 'Belum diisi'">{{ $this->data['lot_no'] ?? 'Belum diisi' }}</dd></div>
        </dl>
        <div class="wms-intake-label-destination"><small>Lokasi tujuan</small><strong>{{ $preview['location'] ?? 'Belum dipilih' }}</strong>
            @if($preview['room'])<p>Kamar {{ $preview['room'] }} · Baris {{ $preview['row'] }} · Kolom {{ $preview['column'] }}</p>@endif
        </div>
    </div>
    <div class="wms-intake-submit">
        <x-filament::button type="submit" wire:loading.attr="disabled" icon="heroicon-o-printer" class="wms-intake-save-button">Simpan &amp; Cetak</x-filament::button>
        <p>Customer &amp; SKU tetap. Langsung lanjut cage berikutnya.</p>
        @if($errors->any())
            <div class="wms-intake-error" role="alert" data-testid="inbound-save-errors"><strong>Belum tersimpan</strong>@foreach(array_unique($errors->all()) as $error)<p>{{ $error }}</p>@endforeach</div>
        @endif
    </div>
</aside>
