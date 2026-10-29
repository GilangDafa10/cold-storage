<x-filament-panels::page>
    <x-outbound-tabs active="data" />
    <div class="min-w-0" style="--kent-status-gap: 0px;">
        @php
            $activeStatus = data_get($this->tableFilters, 'order_status.value') ?: 'all';
            $statusCounts = $this->orderStatusCounts;
        @endphp
        <x-filament::tabs class="kent-status-tabs" aria-label="Status order outbound">
            @foreach (['all' => 'Semua', 'draft' => 'Draft', 'proses' => 'Proses', 'selesai' => 'Selesai'] as $status => $label)
                <x-filament::tabs.item :active="$activeStatus === $status" :badge="$statusCounts[$status]" :aria-selected="$activeStatus === $status ? 'true' : 'false'"
                    wire:click="selectOrderStatus('{{ $status }}')" wire:loading.attr="disabled" wire:target="selectOrderStatus">
                    {{ $label }}
                </x-filament::tabs.item>
            @endforeach
        </x-filament::tabs>
        {{ $this->table }}
    </div>
</x-filament-panels::page>
