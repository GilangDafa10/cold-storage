<x-filament-panels::page>
    <div class="space-y-6">
        <div class="flex flex-wrap items-end gap-4">
            <div class="w-full sm:w-96">
                <x-filament::input.wrapper>
                    <select
                        wire:change="selectOrder($event.target.value)"
                        class="fi-select-input block w-full border-none bg-transparent py-1.5 text-base text-gray-950 focus:ring-0 dark:text-white sm:text-sm"
                    >
                        <option value="" class="text-gray-950">— Pilih Outbound Order —</option>
                        @foreach ($this->selectableOrders as $id => $label)
                            <option value="{{ $id }}" class="text-gray-950" @selected($outboundOrderId == $id)>{{ $label }}</option>
                        @endforeach
                    </select>
                </x-filament::input.wrapper>
            </div>

            @if ($this->outboundOrder)
                <x-filament::button wire:click="generate" icon="heroicon-o-bolt">
                    Generate Pick List (FIFO)
                </x-filament::button>
            @endif
        </div>

        @if ($this->outboundOrder)
            <div class="rounded-lg border border-gray-200 dark:border-gray-700 p-4 bg-gray-50 dark:bg-gray-800 text-sm">
                <span class="font-semibold">{{ $this->outboundOrder->no }}</span>
                — {{ $this->outboundOrder->customer->nama }}
                — Tujuan: {{ $this->outboundOrder->tujuan ?? '—' }}
                — Status: {{ ucfirst($this->outboundOrder->status) }}
            </div>

            {{ $this->table }}
        @else
            <p class="text-sm text-gray-500">Pilih Outbound Order dulu untuk lihat/generate pick list-nya.</p>
        @endif
    </div>
</x-filament-panels::page>
