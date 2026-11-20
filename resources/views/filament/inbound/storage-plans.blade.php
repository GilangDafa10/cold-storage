@php
    $containers = $getChildComponentContainers();
    $addAction = $getAction($getAddActionName());
    $deleteAction = $getAction($getDeleteActionName());
    $infoId = str_replace('.', '-', $getStatePath()).'-info';
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div {{ $attributes->merge($getExtraAttributes(), escape: false) }}>
        <div class="wms-storage-plan-heading">
            <div class="wms-storage-plan-title">
                <h3>{{ $getLabel() }}</h3>
                <span class="wms-storage-plan-count" aria-label="Jumlah SKU">{{ count($containers) }}</span>
                <x-filament::dropdown placement="bottom-start" shift teleport width="wms-storage-plan-info-panel"
                    :wire:key="$infoId" x-on:livewire:navigating.window="close()"
                    x-on:keydown.escape.window="if ($refs.panel?.contains(document.activeElement)) $refs.planInfo?.focus()">
                    <x-slot name="trigger">
                        <button type="button" class="wms-storage-plan-info" x-ref="planInfo" x-on:click.stop="toggle($event)"
                            aria-label="Informasi perkiraan cage" aria-expanded="false" aria-controls="{{ $infoId }}">
                            <x-filament::icon icon="heroicon-o-information-circle" />
                        </button>
                    </x-slot>
                    <p id="{{ $infoId }}" role="note">Perkiraan membantu menentukan lokasi penyimpanan. Jika kosong, sistem menyarankan lantai. Jumlah aktual boleh berbeda.</p>
                </x-filament::dropdown>
            </div>
            @if($isAddable() && $addAction->isVisible())
                {{ $addAction }}
            @endif
        </div>
        <div class="wms-storage-plan-body">
            @if(count($containers))
                <div class="wms-storage-plan-columns" aria-hidden="true"><span>SKU</span><span>Jumlah cage</span><span></span></div>
                <ul class="wms-storage-plan-list">
                    @foreach($containers as $uuid => $item)
                        <li class="wms-storage-plan-row" wire:key="{{ $this->getId() }}.{{ $item->getStatePath() }}.storage-plan">
                            <div class="wms-storage-plan-fields">{{ $item }}</div>
                            <div class="wms-storage-plan-delete">
                                @if($isDeletable() && $deleteAction(['item' => $uuid])->isVisible())
                                    {{ $deleteAction(['item' => $uuid]) }}
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="wms-storage-plan-empty">Belum ada perkiraan SKU.</p>
            @endif
        </div>
    </div>
</x-dynamic-component>
