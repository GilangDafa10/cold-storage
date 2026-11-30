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
            <x-filament::icon-button tag="a" :href="\App\Filament\Pages\InboundWork::getUrl(['order' => $record->order_id, 'cage' => $record->cage_id, 'action' => $continueLabel === 'Koreksi' && $record->cage_id ? 'correctCage' : null])"
                icon="heroicon-o-pencil-square" :label="$continueLabel" :tooltip="$continueLabel" class="wms-table-action wms-table-action--edit" wire:navigate />
        @else
            <x-filament::icon-button disabled icon="heroicon-o-pencil-square" :label="$continueLabel" tooltip="Order belum tersedia" class="wms-table-action wms-table-action--edit" />
        @endif

        @if($hasLabel)
            <x-filament::icon-button wire:click="mountAction('previewLabel', { cage: {{ $record->cage_id }} })" wire:loading.attr="disabled" wire:loading.class="wms-table-action-loading"
                icon="heroicon-o-tag" label="Label" tooltip="Preview label" class="wms-table-action wms-table-action--print" />
        @else
            <x-filament::icon-button disabled icon="heroicon-o-tag" label="Label" tooltip="Label belum tersedia karena belum ada cage" class="wms-table-action wms-table-action--print" />
        @endif

        @if($hasOrder)
            <x-filament::icon-button tag="a" :href="route('inbound-orders.receipt', $record->order_id)"
                target="_blank" rel="noopener noreferrer" icon="heroicon-o-document-text" label="Tanda Terima" tooltip="Tanda Terima" class="wms-table-action wms-table-action--print" />
        @else
            <x-filament::icon-button disabled icon="heroicon-o-document-text" label="Tanda Terima" tooltip="Tanda terima belum tersedia karena belum ada order" class="wms-table-action wms-table-action--print" />
        @endif
    </div>
@elseif($kind === 'outbound')
    @php
        $hasOrder = filled($record->order_id);
        $continueLabel = 'Edit outbound';
    @endphp
    <div class="wms-inbound-row-actions wms-outbound-row-actions" role="group" aria-label="Aksi outbound {{ $record->order_no }}" x-on:click.stop>
        @if($hasOrder)
            <x-filament::icon-button wire:click="mountAction('editDataOrder', { row: '{{ $record->id }}' })" wire:loading.attr="disabled" wire:loading.class="wms-table-action-loading"
                icon="heroicon-o-pencil-square" :label="$continueLabel" :tooltip="$continueLabel" class="wms-table-action wms-table-action--edit" />
            @if($record->quick_load_state === 'open')
                <x-filament::icon-button disabled icon="heroicon-o-document-text" label="Surat Jalan" tooltip="Selesaikan muatan di Outbound Cepat untuk mencetak surat jalan" class="wms-table-action wms-table-action--print" />
            @else
                <x-filament::icon-button tag="a" :href="route('outbound-orders.delivery-note', $record->order_id)"
                    target="_blank" rel="noopener noreferrer" icon="heroicon-o-document-text" label="Surat Jalan" tooltip="Surat Jalan" class="wms-table-action wms-table-action--print" />
            @endif
        @else
            <x-filament::icon-button disabled icon="heroicon-o-pencil-square" :label="$continueLabel" tooltip="Order belum tersedia" class="wms-table-action wms-table-action--edit" />
            <x-filament::icon-button disabled icon="heroicon-o-document-text" label="Surat Jalan" tooltip="Surat jalan belum tersedia karena belum ada order" class="wms-table-action wms-table-action--print" />
        @endif
    </div>
@else
    <div class="wms-operational-links">
        <x-filament::icon-button tag="a" :href="\App\Filament\Pages\InboundData::getUrl(['cage' => $record->cage_id])" icon="heroicon-o-arrow-down-tray" label="Data Penerimaan" tooltip="Data Penerimaan" class="wms-table-action wms-table-action--view" wire:navigate x-on:click.stop />
        <x-filament::icon-button tag="a" :href="\App\Filament\Pages\LaporanMovementLog::getUrl(['cage' => $record->cage_id])" icon="heroicon-o-clock" label="Riwayat" tooltip="Riwayat" class="wms-table-action wms-table-action--view" wire:navigate x-on:click.stop />
    </div>
@endif
