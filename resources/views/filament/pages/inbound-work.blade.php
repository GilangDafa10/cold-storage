<x-filament-panels::page>
    @vite('resources/js/inbound-work.js')
    <x-inbound-tabs active="work" />
    <inbound-work class="wms-inbound-work" data-component-id="{{ $this->getId() }}" data-scan-form>
        @if(!$correctionCageId)
            <x-barcode-scan-input :presentation="true" />
        @endif
        @if($this->incompleteSkuCages->isNotEmpty())
            <section class="wms-outbound-notice" aria-label="SKU perlu dilengkapi" wire:poll.60s="refreshIncompleteSkus">
                <strong>{{ $this->incompleteSkuCages->count() }} cage belum diketahui SKU-nya</strong>
                <p>Lengkapi SKU dalam 24 jam sejak penerimaan dan sebelum dialokasikan ke outbound.</p>
                @php($overdueSkus = $this->incompleteSkuCages->filter(fn ($cage) => $cage->skuCompletionOverdue())->count())
                @if($overdueSkus)
                    <p><strong>{{ $overdueSkus }} cage lewat 24 jam.</strong></p>
                @endif
                @foreach($this->incompleteSkuCages->take(10) as $unknownCage)
                    <p>{{ $unknownCage->cage_id }} · {{ $unknownCage->customer?->nama }}
                        @include('filament.partials.sku-completion-age', ['cage' => $unknownCage])
                        <x-filament::button type="button" size="sm" color="gray" wire:click="mountAction('completeSku', {cage: {{ $unknownCage->id }}})">Lengkapi SKU</x-filament::button>
                    </p>
                @endforeach
            </section>
        @endif
        @if($orderId)
            <div class="wms-inbound-work-heading"><span>{{ $this->currentOrder?->no }}</span><x-filament::button color="gray" outlined wire:click="newReceipt">Penerimaan baru</x-filament::button></div>
        @endif
        @if($this->correctionCage)
            @php($selectedCage = $this->correctionCage)
            <section class="wms-inbound-correction" aria-label="Koreksi siklus cage">
                <div><strong>{{ $selectedCage->cage_id }} · Siklus #{{ $selectedCage->id }}</strong><p>{{ $selectedCage->product?->kode }} · Lot {{ $selectedCage->lot_no }} · {{ $selectedCage->status->label() }} · {{ $selectedCage->stock_status }}</p></div>
                <p>Form dan label menampilkan data penerimaan awal secara baca-saja. Gunakan Ubah untuk koreksi lot, kedaluwarsa, dan kondisi stok.</p>
                <div class="wms-correction-actions" role="group" aria-label="Aksi koreksi cage">
                    {{ $this->correctCageAction }}
                    {{ $this->releasePutawayAction }}
                    {{ $this->deletePendingCageAction }}
                    <x-filament::button tag="a" :href="\App\Filament\Pages\InboundData::getUrl()" color="gray" outlined wire:navigate>Kembali ke Daftar</x-filament::button>
                </div>
            </section>
        @endif
        @if($this->lastCage)
            <section class="wms-inbound-last" aria-label="Penerimaan terakhir">
                <div><strong>{{ $this->lastCage->cage_id }} tersimpan</strong><p>Penerimaan {{ $this->lastCage->receipt_number }} · Tujuan {{ $this->lastCage->planned_location_code }} · Menunggu peletakan</p></div>
                <div class="wms-inbound-last-actions">
                    <button type="button" class="fi-btn fi-color-primary" data-reprint-url="{{ route('inbound-cages.label', $this->lastCage) }}">Cetak ulang label</button>
                    <a href="{{ route('inbound-cages.label', ['cage' => $this->lastCage, 'download' => 1]) }}" target="_blank">Unduh label</a>
                    <a href="{{ route('inbound-orders.receipt', $this->lastCage->inbound_id) }}" target="_blank">Tanda Terima</a>
                </div>
            </section>
        @endif
        <p data-scan-status role="alert" wire:ignore hidden></p>
        <p data-print-status role="status" wire:ignore></p>
        @include('filament.order-sundries')
        <form wire:submit="save" class="wms-inbound-work-form" novalidate>
            <div class="wms-intake-fields">{{ $this->form }}</div>
            @include('filament.inbound.label-preview')
        </form>
        <div wire:ignore data-label-frame></div>
    </inbound-work>
    <x-filament-actions::modals />
</x-filament-panels::page>
