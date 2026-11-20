<x-filament-panels::page>
    @vite('resources/js/outbound-label-print.js')
    <x-outbound-tabs active="data" />
    <outbound-read-feedback class="block min-w-0" data-mode="data" data-component-id="{{ $this->getId() }}" style="--kent-status-gap: 0px;">
        <div data-outbound-read-error class="wms-outbound-refresh-notice" role="alert" hidden wire:ignore>
            <span>Gagal memperbarui hasil. Tabel masih menampilkan hasil sebelumnya.</span>
            <x-filament::button type="button" size="sm" color="gray" data-outbound-retry>Coba lagi</x-filament::button>
        </div>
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
            <span wire:loading.flex wire:target="selectOrderStatus" class="items-center sticky end-0 z-10 shrink-0 px-2" style="background:var(--wms-canvas)" role="status" aria-label="Memuat status transaksi">
                <x-filament::loading-indicator class="h-4 w-4" />
            </span>
        </x-filament::tabs>
        {{ $this->table }}
    </outbound-read-feedback>
</x-filament-panels::page>
