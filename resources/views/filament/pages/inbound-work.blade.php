<x-filament-panels::page>
    @vite('resources/js/inbound-work.js')
    <x-inbound-tabs active="work" />
    <inbound-work class="wms-inbound-work" data-component-id="{{ $this->getId() }}" data-scan-form>
        @if(!$correctionCageId)
            <x-barcode-scan-input :presentation="true" />
        @endif
        @if($this->correctionCage)
            @php($selectedCage = $this->correctionCage)
            <section class="wms-inbound-correction-summary" aria-label="Koreksi siklus cage">
                <div class="wms-correction-identity">
                    <div class="wms-correction-statuses">
                        <x-filament::badge :color="match($selectedCage->status) { \App\CageStatus::PENDING => 'warning', \App\CageStatus::STORED => 'success', \App\CageStatus::OUT => 'gray', default => 'info' }">{{ $selectedCage->status->label() }}</x-filament::badge>
                        <x-filament::badge :color="match($selectedCage->stock_status) { 'Hold' => 'warning', 'Damaged' => 'danger', default => 'success' }">{{ $selectedCage->stock_status }}</x-filament::badge>
                        <x-filament::badge color="gray">Baca saja</x-filament::badge>
                        @include('filament.inbound.field-info', [
                            'infoId' => 'inbound-correction-info',
                            'infoLabel' => 'Informasi siklus penerimaan',
                            'message' => 'Siklus penerimaan #'.$selectedCage->id.'. Form dan label menampilkan penerimaan awal. Gunakan Ubah untuk koreksi lot, kedaluwarsa, atau kondisi stok.',
                        ])
                    </div>
                    <p>{{ $selectedCage->product?->kode }} · {{ $selectedCage->lot_no }} <span>{{ $this->currentOrder?->customer?->nama }}</span></p>
                </div>
                <div class="wms-correction-actions" role="group" aria-label="Aksi koreksi cage">
                    {{ $this->correctCageAction }}
                    {{ $this->correctionActions() }}
                </div>
            </section>
        @endif
        @if($this->lastCage)
            <section class="wms-inbound-last" aria-label="Penerimaan terakhir">
                <div><strong>{{ $this->lastCage->cage_id }} tersimpan</strong><p>Penerimaan {{ $this->lastCage->receipt_number }} · Tujuan {{ $this->lastCage->planned_location_code }} · Menunggu peletakan</p></div>
                <div class="wms-inbound-last-actions">
                    <button type="button" class="fi-btn fi-color-primary" data-cage-id="{{ $lastCageId }}" data-reprint-url="{{ route('inbound-cages.label', $this->lastCage) }}">Cetak ulang label</button>
                    <a href="{{ route('inbound-cages.label', ['cage' => $this->lastCage, 'download' => 1]) }}" target="_blank">Unduh label</a>
                    <a href="{{ route('inbound-orders.receipt', $this->lastCage->inbound_id) }}" target="_blank">Tanda Terima</a>
                </div>
            </section>
        @endif
        <p data-scan-status role="alert" wire:ignore hidden></p>
        <p data-print-status role="status" wire:ignore></p>
        @include('filament.inbound.sundries')
        <form wire:submit="save" class="wms-inbound-work-form" novalidate>
            <div class="wms-intake-fields">{{ $this->form }}</div>
            @include('filament.inbound.label-preview')
        </form>
        <div wire:ignore data-label-frame></div>
        <dialog wire:ignore wire:loading.attr="inert" wire:target="continueSameGoods,startDifferentGoods" data-next-cage-dialog class="wms-next-cage"
            aria-labelledby="next-cage-heading-{{ $this->getId() }}">
            <div class="wms-next-cage-layout">
                <div class="wms-next-cage-summary">
                    <p class="flex items-center gap-2">
                        <x-filament::icon icon="heroicon-o-check-circle" class="h-4 w-4" />
                        Cage tersimpan
                    </p>
                    <strong data-next-cage="code"></strong>
                    <dl>
                        <div><dt>SKU</dt><dd data-next-cage="sku"></dd></div>
                        <div><dt>Lot</dt><dd data-next-cage="lot"></dd></div>
                        <div><dt>Jumlah</dt><dd data-next-cage="quantity"></dd></div>
                    </dl>
                </div>
                <div class="wms-next-cage-decision">
                    <h2 id="next-cage-heading-{{ $this->getId() }}" tabindex="-1" autofocus>Cage berikutnya barang sama?</h2>
                    <p>Lanjutkan dengan <span data-next-cage="product"></span>?</p>
                    <div class="wms-next-cage-actions flex flex-wrap gap-2">
                        <x-filament::button type="button" data-next-choice="same">Lanjut</x-filament::button>
                        <x-filament::button type="button" color="gray" data-next-choice="other">Barang lain</x-filament::button>
                    </div>
                </div>
            </div>
            <x-filament::icon-button type="button" color="gray" icon="heroicon-o-x-mark" label="Tutup popup"
                data-next-choice="close" class="wms-next-cage-close" />
        </dialog>
    </inbound-work>
</x-filament-panels::page>
