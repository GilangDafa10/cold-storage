<x-filament-panels::page>
    <div class="space-y-6">
        <div class="flex flex-wrap items-end gap-4">
            @if ($this->outboundOrder)
                {{-- Order sudah dipilih -- detail lengkapnya sudah ada di
                     kotak info di bawah, jadi di sini cukup aksinya saja
                     (bukan mengulang nomor/nama pelanggan yang sama). --}}
                <x-filament::button wire:click="generate" icon="heroicon-o-bolt">
                    Generate Pick List
                </x-filament::button>

                <x-filament::button wire:click="selectOrder(null)" color="gray" outlined>
                    Ganti Order
                </x-filament::button>
            @else
                {{--
                    Tidy-up (2026-09-03): pemilih order awalnya diganti ke
                    `Forms\Components\Select` resmi Filament (searchable) --
                    TERNYATA panel dropdown-nya tidak pernah kebuka secara
                    visual di halaman custom ini (dicek langsung lewat
                    browser, bukan asumsi -- lihat docblock
                    App\Filament\Pages\PickList untuk detail). User minta
                    "langsung search aja" -- search box polos + hasil
                    langsung di bawahnya begitu ada yang diketik, TANPA
                    langkah klik-buka-dropdown sama sekali.
                --}}
                {{--
                    Audit sistematis (2026-09-08): sm:w-96 & max-h-72 TIDAK
                    ADA di compiled CSS (dicek literal) -- diganti inline
                    style. min(24rem, 100%) sekalian LEBIH baik dari
                    sm:w-96 asli (breakpoint tunggal, "loncat" di 640px) --
                    lebar menyempit mulus mengikuti layar, bukan patah di
                    satu titik breakpoint saja.
                --}}
                <div class="relative" style="width: min(24rem, 100%);">
                    <x-filament::input.wrapper>
                        <x-filament::input
                            type="text"
                            wire:model.live.debounce.300ms="orderSearch"
                            placeholder="Cari nomor order atau nama pelanggan..."
                            autocomplete="off"
                        />
                    </x-filament::input.wrapper>

                    @if (trim($orderSearch) !== '')
                        <div class="absolute z-10 mt-1 w-full rounded-lg border border-gray-200 bg-white shadow-lg overflow-y-auto" style="max-height: 18rem;">
                            @forelse ($this->searchResults as $order)
                                <button
                                    type="button"
                                    wire:click="selectOrder({{ $order->id }})"
                                    wire:key="pick-list-order-{{ $order->id }}"
                                    class="block w-full text-left px-4 py-2 text-sm hover:bg-gray-50"
                                >
                                    <span class="font-semibold">{{ $order->no }}</span> — {{ $order->customer->nama }}
                                </button>
                            @empty
                                <p class="px-4 py-2 text-sm text-gray-500">Tidak ada Outbound Order yang cocok.</p>
                            @endforelse
                        </div>
                    @endif
                </div>
            @endif
        </div>

        @if ($this->outboundOrder)
            <div class="rounded-lg border border-gray-200 p-4 bg-gray-50 text-sm">
                <span class="font-semibold">{{ $this->outboundOrder->no }}</span>
                — {{ $this->outboundOrder->customer->nama }}
                — Tujuan: {{ $this->outboundOrder->tujuan ?? '—' }}
                — Status: {{ ucfirst($this->outboundOrder->status) }}
            </div>

            @if ($this->fifoWarnings->isNotEmpty())
                <div class="space-y-2" role="alert">
                    @foreach ($this->fifoWarnings as $line)
                        <div class="rounded-lg p-4 text-sm" style="border: 1px solid rgb(252 211 77); background: rgb(255 251 235); color: rgb(146 64 14);">
                            <span class="font-semibold">SKU {{ $line->product->kode }}:</span>
                            {{ $line->fifo_warning }}
                        </div>
                    @endforeach
                </div>
            @endif

            {{ $this->table }}
        @else
            <p class="text-sm text-gray-500">Ketik nomor order atau nama pelanggan untuk cari Outbound Order-nya.</p>
        @endif
    </div>
</x-filament-panels::page>
