@php
    $sectionId = $getId();
    $isLocation = $sectionId === 'inbound-location-step';
@endphp

<x-filament::section :heading="$getHeading()" :description="$getDescription()"
    :attributes="\Filament\Support\prepare_inherited_attributes($attributes)->merge(['id' => $sectionId], escape: false)->merge($getExtraAttributes(), escape: false)"
    x-on:expand="isCollapsed = false"
    x-bind:class="{ 'fi-collapsed': isCollapsed }"
    x-on:click="if ($event.target.closest('.fi-section-header') === $el.querySelector(':scope > .fi-section-header') && !$event.target.closest('button, a')) isCollapsed = !isCollapsed">
    <x-slot name="headerEnd">
        @if($sectionId === 'inbound-truck-step')
            @include('filament.inbound.field-info', [
                'infoId' => 'inbound-truck-info',
                'infoLabel' => 'Informasi data truk',
                'message' => 'Data truk digunakan untuk cage dalam kedatangan yang sama. Gunakan Penerimaan baru saat berganti kedatangan.',
            ])
        @endif
        @if($isLocation)
            @include('filament.inbound.field-info', [
                'infoId' => 'inbound-location-info',
                'infoLabel' => 'Informasi lokasi tujuan',
                'message' => 'Lokasi tujuan dicetak pada label. Pakai saran sistem atau pilih petak yang tersedia.'
                    . (!config('app.rack_storage_enabled', false) ? ' Saat ini penyimpanan menggunakan lantai.' : ' Saran rak mempertimbangkan perkiraan jumlah cage dan berat kotor.'),
            ])
        @endif
        @if(!$isLocation || !$this->correctionCageId)
        <x-filament::icon-button icon="heroicon-m-chevron-down" color="gray"
            :label="'Buka atau tutup '.$getHeading()" :aria-controls="$sectionId.'-content'"
            x-bind:aria-expanded="(!isCollapsed).toString()"
            x-bind:class="{ 'rotate-180': !isCollapsed }"
            x-on:click.stop="isCollapsed = !isCollapsed" />
        @endif
    </x-slot>

    @if($isLocation)
        {{ $getChildComponentContainer() }}
    @else
        <div id="{{ $sectionId }}-content" x-show="!isCollapsed">
            {{ $getChildComponentContainer() }}
        </div>
    @endif
</x-filament::section>
