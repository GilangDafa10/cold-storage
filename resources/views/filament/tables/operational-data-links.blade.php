@php($record = $getRecord())
<div class="wms-operational-links">
    @if($kind === 'outbound')
        <a href="{{ \App\Filament\Pages\OutboundWork::getUrl(['order' => $record->order_id]) }}" wire:navigate x-on:click.stop>Lanjut / Koreksi</a>
        <a href="{{ route('outbound-orders.delivery-note', $record->order_id) }}" target="_blank" x-on:click.stop>Surat Jalan ↗</a>
    @elseif($kind === 'inbound')
        <a href="{{ \App\Filament\Pages\InboundWork::getUrl(['order' => $record->order_id, 'cage' => $record->cage_id]) }}" wire:navigate x-on:click.stop>Lanjut / Koreksi</a>
        @if($record->cage_asset_id)
            <a href="{{ $record->intake_token ? route('inbound-cages.label', $record->cage_id) : route('cage-assets.label', $record->cage_asset_id) }}" target="_blank" x-on:click.stop>Label ↗</a>
        @endif
        <a href="{{ route('inbound-orders.receipt', $record->order_id) }}" target="_blank" x-on:click.stop>Tanda Terima ↗</a>
    @else
        <a href="{{ \App\Filament\Pages\InboundData::getUrl(['cage' => $record->cage_id]) }}" wire:navigate x-on:click.stop>Data Penerimaan</a>
        <a href="{{ \App\Filament\Pages\LaporanMovementLog::getUrl(['cage' => $record->cage_id]) }}" wire:navigate x-on:click.stop>Riwayat</a>
    @endif
</div>
