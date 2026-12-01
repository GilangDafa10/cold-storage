@php($preview = $this->labelPreview)
<aside class="wms-intake-preview" aria-label="Preview label dan simpan" data-testid="inbound-label-preview">
    <div class="wms-intake-preview-heading"><h2>Preview label</h2><span>Pratinjau</span></div>
    <div class="wms-intake-label" x-data="{
        number(value) { return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(Number(value)); },
        net() { const gross = $wire.data.gross_kg; const tare = $wire.data.tare_kg ?? @js($preview['tare']); return gross !== null && gross !== '' && tare !== null && Number(gross) > Number(tare) ? this.number(Number(gross) - Number(tare)) + ' kg' : null; }
    }">
        <div class="wms-intake-label-destination"><small>Lokasi tujuan</small><strong>{{ $preview['location'] ?? 'Belum dipilih' }}</strong></div>
        <p class="wms-intake-label-customer">{{ $preview['customer'] ?? 'Pilih customer' }}</p>
        @if($preview['barcode'])<img class="wms-intake-barcode" src="{{ $preview['barcode'] }}" alt="Barcode {{ $preview['cage'] }}">@else<div class="wms-intake-barcode-placeholder">Barcode nomor penerimaan dibuat saat disimpan</div>@endif
        @if($this->correctionCage?->receipt_number)
            <p>Penerimaan {{ $this->correctionCage->receipt_number }}</p>
        @endif
        <h3 class="wms-intake-label-cage">{{ $preview['cage'] ?? 'Scan kode cage' }}</h3>
        <p>{{ $preview['product'] ?? 'Pilih SKU / produk' }}</p>
        <dl>
            <div><dt>Nomor lot</dt><dd x-text="$wire.data.lot_no || 'Otomatis dari kontainer/order + tanggal'">{{ $this->data['lot_no'] ?? 'Belum diisi' }}</dd></div>
            <div><dt>Tanggal masuk</dt><dd>{{ $this->correctionCage?->tgl_masuk?->format('d/m/Y') ?? $this->currentOrder?->tanggal?->format('d/m/Y') ?? today()->format('d/m/Y') }}</dd></div>
            <div><dt>Kedaluwarsa</dt><dd><x-table-value :value="$preview['expiry']" /></dd></div>
        </dl>
        <div class="wms-intake-label-balances">
            <div class="wms-intake-label-qty"><small x-text="$wire.data.jumlah_dus !== null && $wire.data.jumlah_dus !== '' && $wire.data.jumlah_dus !== undefined ? 'QTY (DUS)' : 'BERAT BERSIH (kg)'"></small><strong><x-live-table-value expression="$wire.data.jumlah_dus != null && $wire.data.jumlah_dus !== '' ? number($wire.data.jumlah_dus) : net()" /></strong></div>
            <div><small>Berat bersih</small><strong><x-live-table-value expression="net()" /></strong><small x-text="($wire.data.tare_kg ?? @js($preview['tare'])) === null ? 'Tare: -' : 'Tare: ' + number($wire.data.tare_kg ?? @js($preview['tare'])) + ' kg'">Tare: {{ $preview['tare'] === null ? '-' : number_format($preview['tare'], 2).' kg' }}</small><div class="wms-intake-label-initials">Paraf petugas</div></div>
        </div>
        <p class="wms-intake-label-brand">{{ config('print.company.name') }}</p>
        <p class="wms-intake-label-paper">100 × 150 mm · {{ $preview['copies'] }} label per {{ $preview['untagged'] ? 'palet' : 'cage' }}</p>
    </div>
    @if(!$this->correctionCageId)
    <div class="wms-intake-submit">
        <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="save" icon="heroicon-o-printer" class="wms-intake-save-button">Simpan &amp; Cetak</x-filament::button>
        <p>Setelah cetak, pilih Lanjut atau Barang lain untuk truk ini.</p>
        @if($errors->any())
            <div class="wms-intake-error" role="alert" data-testid="inbound-save-errors"><strong>Belum tersimpan</strong>@foreach(array_unique($errors->all()) as $error)<p>{{ $error }}</p>@endforeach</div>
        @endif
    </div>
    @endif
</aside>
