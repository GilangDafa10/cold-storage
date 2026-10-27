<x-filament-panels::page>
    @vite('resources/js/inbound-work.js')
    <x-inbound-tabs active="work" />
    <inbound-work class="wms-inbound-work" data-component-id="{{ $this->getId() }}">
        <div class="wms-inbound-work-heading">
            <div><h2>{{ $this->currentOrder?->no ?? 'Penerimaan baru' }}</h2><p>Catat satu cage, simpan dan cetak, lalu lanjut cage berikutnya.</p></div>
            @if($orderId)<x-filament::button color="gray" outlined wire:click="newReceipt">Penerimaan baru</x-filament::button>@endif
        </div>
        @if($this->correctionCage)
            @php($selectedCage = $this->correctionCage)
            <section class="wms-inbound-correction" aria-label="Koreksi siklus cage">
                <div><strong>{{ $selectedCage->cage_id }} · Siklus #{{ $selectedCage->id }}</strong><p>{{ $selectedCage->product?->kode }} · Lot {{ $selectedCage->lot_no }} · {{ $selectedCage->status->label() }} · {{ $selectedCage->stock_status }}</p></div>
                <p>Koreksi hanya lot, expiry, dan kondisi stok. Data stok serta identitas cage mengikuti transaksi asal.</p>
                <div class="wms-correction-actions">
                    {{ $this->correctCageAction }}
                    {{ $this->deletePendingCageAction }}
                    <a href="{{ \App\Filament\Pages\InboundData::getUrl(['cage' => $selectedCage->id]) }}" wire:navigate>Data siklus ini →</a>
                </div>
            </section>
        @endif
        @if($this->lastCage)
            <section class="wms-inbound-last" aria-label="Penerimaan terakhir">
                <div><strong>{{ $this->lastCage->cage_id }} tersimpan</strong><p>Tujuan {{ $this->lastCage->planned_location_code }} · Menunggu peletakan</p></div>
                <div class="wms-inbound-last-actions">
                    <button type="button" class="fi-btn fi-color-primary" data-reprint-url="{{ route('inbound-cages.label', $this->lastCage) }}">Cetak ulang label</button>
                    <a href="{{ route('inbound-cages.label', ['cage' => $this->lastCage, 'download' => 1]) }}" target="_blank">Unduh label</a>
                    <a href="{{ route('inbound-orders.receipt', $this->lastCage->inbound_id) }}" target="_blank">Tanda Terima</a>
                </div>
            </section>
        @endif
        <p data-print-status role="status" wire:ignore></p>
        <form wire:submit="save" class="wms-inbound-work-form">
            {{ $this->form }}
            <div class="wms-inbound-save"><span>Barcode dan lokasi tujuan akan tercetak pada label.</span><x-filament::button type="submit" wire:loading.attr="disabled" wire:target="save" icon="heroicon-o-printer">Simpan &amp; Cetak Label</x-filament::button></div>
        </form>
        <div wire:ignore data-label-frame></div>
    </inbound-work>
    <x-filament-actions::modals />
</x-filament-panels::page>
