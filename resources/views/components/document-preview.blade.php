<div
    x-data="documentPreview"
    x-bind:class="{ 'wms-label-preview': isLabel }"
    x-on:click="const link = $event.target.closest('a[data-document-preview]'); if (link && !$event.ctrlKey && !$event.metaKey && !$event.shiftKey && !$event.altKey) { $event.preventDefault(); $event.stopPropagation(); openDocument(link); }"
    x-on:modal-closed.capture="if ($event.detail.id === 'document-preview') resetDocument()"
>
    {{ $slot }}
    <x-filament::modal id="document-preview" aria-labelledby="document-preview-title" width="7xl" sticky-header :close-button="false" class="wms-document-modal" :extra-modal-window-attribute-bag="new \Illuminate\View\ComponentAttributeBag(['class' => 'wms-document-window'])">
        <x-slot name="header">
            <div class="wms-document-toolbar">
                <h2 id="document-preview-title" class="wms-document-title" x-text="title">Preview dokumen</h2>
                <div class="wms-document-actions">
                    <label class="wms-document-zoom">Ukuran
                        <select aria-label="Ukuran preview" x-model="zoom" x-on:change="resizeDocument()">
                            <option value="fit">Pas layar</option>
                            <option value="0.75">75%</option>
                            <option value="1">100%</option>
                            <option value="1.25">125%</option>
                            <option value="1.5">150%</option>
                        </select>
                    </label>
                    <a class="wms-document-original" x-bind:href="originalUrl" target="_blank" rel="noopener">Buka dokumen</a>
                    <x-filament::button x-on:click="printDocument()" x-bind:disabled="!ready">Cetak</x-filament::button>
                    <x-filament::button color="gray" x-on:click="$dispatch('close-modal', { id: 'document-preview' })">Tutup</x-filament::button>
                </div>
            </div>
        </x-slot>
        <div class="wms-document-stage" x-ref="stage" x-bind:aria-busy="loading">
            <p class="wms-document-status" role="status" x-show="loading">Menyiapkan preview dokumen…</p>
            <p class="wms-document-status" role="alert" x-show="error" x-text="error" x-cloak></p>
            <div wire:ignore x-ref="frameHost" class="wms-document-frame-host"></div>
        </div>
    </x-filament::modal>
</div>
