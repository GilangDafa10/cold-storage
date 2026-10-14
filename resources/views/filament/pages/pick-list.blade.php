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

            <div class="wms-pick-mobile">
                @forelse ($this->getTableRecords() as $pick)
                    <article class="wms-pick-card" wire:key="mobile-pick-{{ $pick->id }}" aria-label="Cage {{ $pick->cage->cage_id }}">
                        <div class="wms-pick-card-header">
                            <div>
                                <a class="wms-pick-card-code font-mono" href="{{ \App\Filament\Resources\CageResource::getUrl('view', ['record' => $pick->cage]) }}" target="_blank" rel="noopener">{{ $pick->cage->cage_id }}</a>
                                <div class="text-sm wms-operational-code">SKU {{ $pick->outboundLine->product->kode }}</div>
                            </div>
                            <div class="wms-pick-card-qty"><strong>{{ $pick->dus_rencana }} dus</strong><span class="text-sm text-gray-600">Rencana pengambilan</span></div>
                        </div>
                        <dl class="wms-pick-card-detail">
                            <div><dt>Lokasi · sisa cage</dt><dd>{{ $pick->cage->location?->kode ?? 'Belum tersedia' }} · {{ $pick->cage->jumlah_dus_sisa }} dus</dd></div>
                            <div><dt>Kelompok FIFO</dt><dd class="wms-pick-group">{{ $pick->fifo_group_label ?? 'Kelompok historis belum tersedia' }}</dd></div>
                            <div><dt>Alasan rekomendasi</dt><dd>{{ $pick->fifo_selection_reason ?? 'Alasan pemilihan asli belum tersedia untuk data lama.' }}</dd></div>
                            <div><dt>Kedaluwarsa · berat keluar</dt><dd @if ($pick->cage->expiry_date?->lt(today())) style="color: rgb(var(--danger-700));" @endif>{{ $pick->cage->expiry_date?->lt(today()) ? 'Sudah expired · ' : '' }}{{ $pick->cage->expiry_date?->format('d/m/Y') ?? 'Tidak diisi' }} · {{ $pick->net_kg_keluar !== null ? number_format((float) $pick->net_kg_keluar, 2).' kg' : '≈ '.number_format($pick->dus_rencana * (float) $pick->outboundLine->product->berat_per_dus, 2).' kg' }}</dd></div>
                        </dl>
                        @php($expiryAlternative = $this->expiryAlternatives[$pick->id] ?? null)
                        @if ($expiryAlternative)
                            <p class="text-sm" style="margin-bottom: 0.75rem; color: rgb(var(--warning-800));">Cage {{ $expiryAlternative->cage_id }} kedaluwarsa lebih dekat ({{ $expiryAlternative->expiry_date->format('d/m/Y') }}).</p>
                        @endif
                        @if ($pick->picked_at === null)
                            <x-filament::button class="wms-pick-card-action" color="gray" outlined icon="heroicon-o-arrow-path" wire:click="mountTableAction('override', '{{ $pick->id }}')">Ganti Cage</x-filament::button>
                        @else
                            <span class="text-sm" style="color: rgb(var(--success-700));">Pengambilan dikonfirmasi</span>
                        @endif
                    </article>
                @empty
                    <p class="text-sm text-gray-600">Belum ada cage pada pick list order ini.</p>
                @endforelse
            </div>
            <div class="wms-pick-table">{{ $this->table }}</div>
        @else
            <p class="text-sm text-gray-500">Ketik nomor order atau nama pelanggan untuk cari Outbound Order-nya.</p>
        @endif
    </div>
</x-filament-panels::page>
