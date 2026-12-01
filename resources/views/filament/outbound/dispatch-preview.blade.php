@php($preview = $this->dispatchPreview)
<aside class="wms-dispatch-preview" aria-label="Preview pengeluaran dan simpan" data-testid="outbound-preview">
    <div class="wms-dispatch-preview-heading"><h2>Preview pengeluaran</h2><span>Pratinjau</span></div>
    <div class="wms-dispatch-preview-sheet">
        <p class="wms-dispatch-preview-brand">{{ config('print.company.name') }}</p>
        <h3>{{ $this->currentOrder?->no ?? 'Outbound baru' }}</h3>
        <p class="wms-dispatch-preview-customer">{{ $preview['customer'] ?? 'Pilih customer' }}</p>
        <div class="wms-dispatch-preview-products">
            @forelse($preview['items'] as $item)
                <div><span>{{ $item['code'] }} — {{ $item['name'] }}</span><strong><x-table-value :value="$item['quantity']" /></strong></div>
            @empty
                <p>Pilih SKU / produk</p>
            @endforelse
        </div>
        <p class="wms-dispatch-preview-allocation">Alokasi cage mengikuti FIFO/FEFO</p>
        <dl>
            <div><dt>Jumlah permintaan</dt><dd data-testid="outbound-preview-total"><x-table-value :value="$preview['total']" /></dd></div>
            <div><dt>Jumlah SKU</dt><dd>{{ $preview['sku_count'] }} SKU</dd></div>
            <div><dt>Kendaraan</dt><dd>{{ filled($this->data['no_kendaraan'] ?? null) ? $this->data['no_kendaraan'] : 'Belum diisi' }}</dd></div>
        </dl>
        <div class="wms-dispatch-preview-destination"><small>Tujuan pengiriman</small><strong>{{ filled($this->data['tujuan'] ?? null) ? $this->data['tujuan'] : 'Belum diisi' }}</strong><p>{{ ($this->currentOrder?->tanggal ?? today())->translatedFormat('j F Y') }}</p></div>
    </div>
    <div class="wms-dispatch-submit">
        <x-filament::button type="submit" form-id="outbound-order-form" wire:loading.attr="disabled" wire:target="save" icon="heroicon-o-arrow-up-tray">{{ $this->currentOrder && (!$this->currentOrder->dock_finalization || $this->currentOrder->status === 'selesai') ? 'Simpan Detail Pengiriman' : ($this->currentOrder?->hasConfirmedPicks() ? 'Simpan & Siapkan Sisa Permintaan' : 'Simpan Outbound') }}</x-filament::button>
        <p>Tugas tersedia di Forklift → Pengambilan. Stok keluar saat finalisasi muat.</p>
        @if(!$this->getMountedAction() && $errors->any())
            <div class="wms-dispatch-save-errors" role="alert" data-testid="outbound-save-errors"><strong>Outbound belum tersimpan</strong>@foreach(array_unique($errors->all()) as $error)<p>{{ $error }}</p>@endforeach</div>
        @endif
    </div>
    @if($this->currentOrder && ! $this->currentOrder->isQuickLoadOpen())
        <a class="wms-dispatch-preview-document" href="{{ route('outbound-orders.delivery-note', $this->currentOrder) }}" target="_blank" rel="noopener noreferrer"><x-filament::icon icon="heroicon-o-document-text" />{{ $this->currentOrder->picks->whereNotNull('gateout_at')->isEmpty() ? 'Pratinjau Surat Jalan' : 'Cetak Surat Jalan' }}</a>
    @endif
</aside>
