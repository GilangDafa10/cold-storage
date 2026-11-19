@php($record = $getRecord())
<div class="wms-operational-links">
    @if($kind === 'outbound')
        <x-filament::icon-button tag="a" class="wms-table-action wms-table-action--print" icon="heroicon-o-document-text" label="Surat Jalan" tooltip="Surat Jalan" data-document-preview data-document-title="Surat Jalan · {{ $record->order_no }}" :href="route('outbound-orders.delivery-note', $record->order_id)" target="_blank" />
    @else
        @if($record->cage_asset_id)
            <x-filament::icon-button tag="a" class="wms-table-action wms-table-action--print" icon="heroicon-o-tag" label="Label" tooltip="Label" data-document-preview data-document-label data-document-title="Label · {{ $record->cage_code }}" :href="route('inbound-cages.label', $record->cage_id)" target="_blank" />
        @endif
        <x-filament::icon-button tag="a" class="wms-table-action wms-table-action--print" icon="heroicon-o-document-text" label="Tanda Terima" tooltip="Tanda Terima" data-document-preview data-document-title="Tanda Terima · {{ $record->order_no }}" :href="route('inbound-orders.receipt', $record->order_id)" target="_blank" />
    @endif
</div>
