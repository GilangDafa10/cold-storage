@php
    $record = $getRecord();
@endphp
@if($kind === 'inbound')
    @php
        $hasOrder = filled($record->order_id);
        $hasLabel = filled($record->cage_asset_id) && filled($record->cage_id);
        $continueLabel = $record->order_status === 'selesai' ? 'Koreksi' : 'Lanjut';
    @endphp
    <div class="wms-inbound-row-actions" role="group" aria-label="Aksi inbound {{ $record->order_no }}" x-on:click.stop>
        @if($hasOrder)
            <x-filament::button tag="a" :href="\App\Filament\Pages\InboundWork::getUrl(['order' => $record->order_id, 'cage' => $record->cage_id])"
                icon="heroicon-o-pencil-square" size="sm" class="wms-inbound-row-primary" wire:navigate>{{ $continueLabel }}</x-filament::button>
        @else
            <x-filament::button disabled color="gray" icon="heroicon-o-pencil-square" size="sm" aria-disabled="true" title="Order belum tersedia.">{{ $continueLabel }}</x-filament::button>
        @endif

        @if($hasLabel)
            <x-filament::button tag="a" :href="$record->intake_token ? route('inbound-cages.label', $record->cage_id) : route('cage-assets.label', $record->cage_asset_id)"
                target="_blank" rel="noopener noreferrer" color="gray" icon="heroicon-o-tag" size="sm">Label</x-filament::button>
        @else
            <x-filament::button disabled color="gray" icon="heroicon-o-tag" size="sm" aria-disabled="true" title="Label belum tersedia karena belum ada cage.">Label</x-filament::button>
        @endif

        @if($hasOrder)
            <x-filament::button tag="a" :href="route('inbound-orders.receipt', $record->order_id)"
                target="_blank" rel="noopener noreferrer" color="gray" icon="heroicon-o-document-text" size="sm">Tanda Terima</x-filament::button>
        @else
            <x-filament::button disabled color="gray" icon="heroicon-o-document-text" size="sm" aria-disabled="true" title="Tanda terima belum tersedia karena belum ada order.">Tanda Terima</x-filament::button>
        @endif
    </div>
@elseif($kind === 'outbound')
    @php
        $hasOrder = filled($record->order_id);
        $continueLabel = $record->order_status === 'selesai' ? 'Koreksi' : 'Lanjut';
    @endphp
    <div class="wms-inbound-row-actions wms-outbound-row-actions" role="group" aria-label="Aksi outbound {{ $record->order_no }}" x-on:click.stop>
        @if($hasOrder)
            <x-filament::button tag="a" :href="\App\Filament\Pages\OutboundWork::getUrl(['order' => $record->order_id])"
                icon="heroicon-o-pencil-square" size="sm" class="wms-inbound-row-primary" wire:navigate>{{ $continueLabel }}</x-filament::button>
            <x-filament::button tag="a" :href="route('outbound-orders.delivery-note', $record->order_id)"
                target="_blank" rel="noopener noreferrer" color="gray" icon="heroicon-o-document-text" size="sm">Surat Jalan</x-filament::button>
        @else
            <x-filament::button disabled color="gray" icon="heroicon-o-pencil-square" size="sm" aria-disabled="true" title="Order belum tersedia.">{{ $continueLabel }}</x-filament::button>
            <x-filament::button disabled color="gray" icon="heroicon-o-document-text" size="sm" aria-disabled="true" title="Surat jalan belum tersedia karena belum ada order.">Surat Jalan</x-filament::button>
        @endif
    </div>
@else
    <div class="wms-operational-links">
        <a href="{{ \App\Filament\Pages\InboundData::getUrl(['cage' => $record->cage_id]) }}" wire:navigate x-on:click.stop>Data Penerimaan</a>
        <a href="{{ \App\Filament\Pages\LaporanMovementLog::getUrl(['cage' => $record->cage_id]) }}" wire:navigate x-on:click.stop>Riwayat</a>
    </div>
@endif
