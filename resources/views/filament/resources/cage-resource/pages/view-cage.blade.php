<x-filament-panels::page
    @class([
        'fi-resource-view-record-page',
        'wms-warehouse-cage-detail',
        'fi-resource-' . str_replace('/', '-', $this->getResource()::getSlug()),
        'fi-resource-record-' . $record->getKey(),
    ])
>
    <aside class="wms-inspection-notice" aria-label="Status cage">
        <x-heroicon-o-archive-box aria-hidden="true" />
        <div>
            <h2>{{ $record->cage_id }} · {{ $record->operationalStatusLabel() }}</h2>
            <p>{{ $record->isInTransit() ? 'Cage sudah diambil dari petak dan berada di area transit.' : match ($record->status) {
                \App\CageStatus::PENDING => 'Cage sudah diterima dan menunggu konfirmasi peletakan di lokasi gudang.',
                \App\CageStatus::STORED => 'Cage tersimpan di gudang. Kelayakan pengambilan tetap mengikuti kondisi stok, kedaluwarsa, dan reservasi.',
                \App\CageStatus::PARTIAL => 'Sebagian isi sudah diambil. Identitas cage dan tanggal masuk tetap mengikuti penerimaan awal.',
                \App\CageStatus::PICKED => 'Cage sudah diambil dan menunggu konfirmasi keluar gudang. Posisi penyimpanan sudah dibebaskan; lokasi yang masih tercatat merupakan riwayat.',
                \App\CageStatus::OUT => 'Siklus isi ini sudah keluar gudang. Lokasi yang masih tercatat merupakan riwayat penyimpanan.',
            } }}</p>
        </div>
    </aside>

    @php
        $relationManagers = $this->getRelationManagers();
        $hasCombinedRelationManagerTabsWithContent = $this->hasCombinedRelationManagerTabsWithContent();
    @endphp

    @if ((! $hasCombinedRelationManagerTabsWithContent) || (! count($relationManagers)))
        @if ($this->hasInfolist())
            {{ $this->infolist }}
        @else
            <div
                wire:key="{{ $this->getId() }}.forms.{{ $this->getFormStatePath() }}"
            >
                {{ $this->form }}
            </div>
        @endif
    @endif

    @if (count($relationManagers))
        <x-filament-panels::resources.relation-managers
            :active-locale="isset($activeLocale) ? $activeLocale : null"
            :active-manager="$this->activeRelationManager ?? ($hasCombinedRelationManagerTabsWithContent ? null : array_key_first($relationManagers))"
            :content-tab-label="$this->getContentTabLabel()"
            :content-tab-icon="$this->getContentTabIcon()"
            :content-tab-position="$this->getContentTabPosition()"
            :managers="$relationManagers"
            :owner-record="$record"
            :page-class="static::class"
        >
            @if ($hasCombinedRelationManagerTabsWithContent)
                <x-slot name="content">
                    @if ($this->hasInfolist())
                        {{ $this->infolist }}
                    @else
                        {{ $this->form }}
                    @endif
                </x-slot>
            @endif
        </x-filament-panels::resources.relation-managers>
    @endif
</x-filament-panels::page>
