@php
    $record = $getRecord();
@endphp
<div @class(['wms-operational-links', 'wms-data-row-actions' => $kind !== 'stock'])>
    @if($kind !== 'stock')
        @php
            $isCage = $kind === 'inbound' && $record->cage_id;
            $target = $isCage ? \App\Models\Cage::find($record->cage_id) : ($kind === 'inbound' ? \App\Models\InboundOrder::find($record->order_id) : \App\Models\OutboundOrder::find($record->order_id));
            $editReason = $target && \Illuminate\Support\Facades\Gate::allows('update', $target) ? ($isCage ? app(\App\Services\CageManagementService::class)->editBlockReason($target) : null) : 'Anda tidak memiliki izin edit.';
            $editTooltip = $editReason === 'Anda tidak memiliki izin edit.' ? 'Tidak ada izin edit' : 'Transaksi sudah diproses';
            $deleteReason = $target && \Illuminate\Support\Facades\Gate::allows('delete', $target) ? ($isCage ? app(\App\Services\CageManagementService::class)->deleteBlockReason($target) : null) : 'Status transaksi atau izin akun tidak mengizinkan penghapusan.';
            $deleteTooltip = match (true) {
                !(auth()->user()?->role?->canDelete() ?? false) => 'Tidak ada izin hapus',
                str_contains($deleteReason ?? '', 'tagihan') => 'Terkait tagihan',
                str_contains($deleteReason ?? '', 'perubahan stok') => 'Stok sudah berubah',
                str_contains($deleteReason ?? '', 'pengambilan atau perpindahan') => 'Terkait aktivitas gudang',
                default => 'Transaksi sudah diproses',
            };
            $arguments = \Illuminate\Support\Js::from(['row' => $record->id]);
        @endphp
        <div class="wms-data-action-buttons">
            @if($editReason !== null)
                <span x-data="{}" x-tooltip="{ content: @js($editTooltip), theme: $store.theme }" tabindex="0" style="display:inline-flex;cursor:not-allowed">
            @endif
            <x-filament::icon-button class="wms-data-action--edit" icon="heroicon-o-pencil-square" label="Edit" :tooltip="$editReason === null ? 'Edit' : null" :disabled="$editReason !== null" wire:click.stop="mountAction('{{ $isCage ? 'editDataCage' : 'editDataOrder' }}', {{ $arguments }})" />
            @if($editReason !== null)
                </span>
            @endif
            @if($deleteReason !== null)
                <span x-data="{}" x-tooltip="{ content: @js($deleteTooltip), theme: $store.theme }" tabindex="0" style="display:inline-flex;cursor:not-allowed">
            @endif
            <x-filament::icon-button class="wms-data-action--delete" icon="heroicon-o-trash" label="Hapus" color="danger" :tooltip="$deleteReason === null ? 'Hapus' : null" :disabled="$deleteReason !== null" wire:click.stop="mountAction('{{ $isCage ? 'deleteDataCage' : 'deleteDataOrder' }}', {{ $arguments }})" />
            @if($deleteReason !== null)
                </span>
            @endif
        </div>
    @else
        <a href="{{ \App\Filament\Pages\InboundData::getUrl(['cage' => $record->cage_id]) }}" wire:navigate x-on:click.stop>Data Penerimaan</a>
        <a href="{{ \App\Filament\Pages\LaporanMovementLog::getUrl(['cage' => $record->cage_id]) }}" wire:navigate x-on:click.stop>Riwayat</a>
    @endif
</div>
