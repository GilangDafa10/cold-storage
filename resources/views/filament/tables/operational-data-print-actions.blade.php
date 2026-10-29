@php($record = $getRecord())
<div class="wms-operational-links">
    @if($kind === 'outbound')
        <a class="wms-print-button wms-print-button--delivery" data-document-preview data-document-title="Surat Jalan · {{ $record->order_no }}" href="{{ route('outbound-orders.delivery-note', $record->order_id) }}" target="_blank">Surat Jalan</a>
    @else
        @if($record->cage_asset_id)
            <a class="wms-print-button wms-print-button--label" data-document-preview data-document-label data-document-title="Label · {{ $record->cage_code }}" href="{{ $record->intake_token ? route('inbound-cages.label', $record->cage_id) : route('cage-assets.label', $record->cage_asset_id) }}" target="_blank">Label</a>
        @endif
        <a class="wms-print-button wms-print-button--receipt" data-document-preview data-document-title="Tanda Terima · {{ $record->order_no }}" href="{{ route('inbound-orders.receipt', $record->order_id) }}" target="_blank">Tanda Terima</a>
    @endif
</div>
