<x-filament-panels::page>
    <x-inbound-tabs active="orders" />
    <div class="min-w-0" style="--kent-status-gap: 0px;" x-data="{
            status: $wire.tableFilters.order_status.value,
            failedStatus: null,
            cleanup: null,
            labels: { all: 'Semua', draft: 'Draft', proses: 'Proses', selesai: 'Selesai' },
            init() {
                this.$watch('$wire.tableFilters.order_status.value', value => { this.status = value });
                this.cleanup = Livewire.hook('commit', ({ component, commit, succeed, fail }) => {
                    if (component.id !== this.$wire.$id) return;
                    const selection = commit.calls.filter(call => call.method === 'selectOrderStatus').at(-1);
                    if (!selection) return;
                    const requested = selection.params[0];
                    this.failedStatus = null;
                    succeed(() => { this.status = this.$wire.tableFilters.order_status.value; this.failedStatus = null });
                    fail(() => {
                        this.status = this.$wire.tableFilters.order_status.value;
                        this.failedStatus = requested;
                    });
                });
            },
            destroy() { this.cleanup?.() },
        }"
        wire:loading.class="opacity-50" wire:loading.attr="inert" wire:target="selectOrderStatus">
        <div x-cloak x-show="failedStatus !== null" role="alert" class="wms-inbound-date-error">
            <span x-text="'Gagal memuat ' + labels[failedStatus] + '. Tabel tetap menampilkan ' + labels[status || 'all'] + '.'"></span>
            <x-filament::button type="button" size="sm" color="gray"
                x-on:click="const retry = failedStatus; status = retry === 'all' ? null : retry; $wire.selectOrderStatus(retry)"
                wire:loading.attr="disabled" wire:target="selectOrderStatus">Coba lagi</x-filament::button>
        </div>
        @php
            $activeStatus = data_get($this->tableFilters, 'order_status.value') ?: 'all';
            $statusCounts = $this->orderStatusCounts;
        @endphp
        <x-filament::tabs class="kent-status-tabs" aria-label="Status order inbound">
            @foreach (['all' => 'Semua', 'draft' => 'Draft', 'proses' => 'Proses', 'selesai' => 'Selesai'] as $status => $label)
                @php($statusExpression = "(status || 'all') === '{$status}'")
                <x-filament::tabs.item :active="$activeStatus === $status" :badge="$statusCounts[$status]"
                    :alpine-active="$statusExpression"
                    :aria-selected="$activeStatus === $status ? 'true' : 'false'"
                    :x-bind:aria-selected="$statusExpression"
                    :x-on:click="'status = '.\Illuminate\Support\Js::from($status === 'all' ? null : $status)"
                    wire:click="selectOrderStatus('{{ $status }}')" wire:loading.attr="disabled" wire:target="selectOrderStatus">
                    {{ $label }}
                </x-filament::tabs.item>
            @endforeach
            <span wire:loading.delay.flex wire:target="selectOrderStatus" class="items-center sticky end-0 z-10 shrink-0 px-2" style="display:none; align-self:center; background:var(--wms-canvas)" role="status" aria-label="Memuat status transaksi">
                <x-filament::loading-indicator class="h-4 w-4" />
            </span>
        </x-filament::tabs>
        {{ $this->table }}
    </div>
</x-filament-panels::page>
