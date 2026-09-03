<x-filament-panels::page>
    <div class="space-y-6">
        <div class="flex flex-wrap items-end gap-4">
            <div class="w-full sm:w-96">
                {{ $this->form }}
            </div>

            @if ($this->outboundOrder)
                <x-filament::button wire:click="generate" icon="heroicon-o-bolt">
                    Generate Pick List
                </x-filament::button>
            @endif
        </div>

        @if ($this->outboundOrder)
            <div class="rounded-lg border border-gray-200 p-4 bg-gray-50 text-sm">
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
