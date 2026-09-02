<x-filament-panels::page>
    <div class="space-y-6">
        <div class="w-full sm:w-96">
            <x-filament::input.wrapper>
                <select
                    wire:change="selectOrder($event.target.value)"
                    class="fi-select-input block w-full border-none bg-transparent py-1.5 text-base text-gray-950 focus:ring-0 sm:text-sm"
                >
                    <option value="" class="text-gray-950">— Pilih Outbound Order —</option>
                    @foreach ($this->selectableOrders as $id => $label)
                        <option value="{{ $id }}" class="text-gray-950" @selected($outboundOrderId == $id)>{{ $label }}</option>
                    @endforeach
                </select>
            </x-filament::input.wrapper>
        </div>

        @if ($outboundOrderId)
            {{-- Info cage yang sedang diproses --}}
            @if ($this->scannedPick)
                <div class="rounded-lg border border-gray-200 p-4 bg-gray-50">
                    <div class="text-sm text-gray-500">Sedang diproses</div>
                    <div class="font-mono text-lg font-bold">{{ $this->scannedPick->cage->cage_id }}</div>
                    <div class="text-sm">{{ $this->scannedPick->cage->product->kode }} — rencana {{ $this->scannedPick->dus_rencana }} dus, sisa di cage {{ $this->scannedPick->cage->jumlah_dus_sisa }} dus</div>
                </div>
            @endif

            @if ($step === 'cage')
                <x-barcode-scan-input
                    label="Scan barcode/QR cage"
                    :status="$status"
                    :message="$message"
                />
            @elseif ($step === 'confirm-dus')
                <div class="rounded-lg border-2 border-primary-500 wms-bg-primary-tint p-4 space-y-3">
                    <label class="block text-sm font-medium">Jumlah dus aktual diambil</label>
                    <input
                        type="number"
                        wire:model="dusAktual"
                        min="1"
                        max="{{ $this->scannedPick?->cage->jumlah_dus_sisa }}"
                        class="fi-input block w-full rounded-lg border-gray-300 text-lg font-mono"
                    >
                    <x-filament::button wire:click="confirmDus">
                        Konfirmasi Jumlah
                    </x-filament::button>
                    @if ($message)
                        <p class="text-sm text-danger-600">{{ $message }}</p>
                    @endif
                </div>
            @elseif ($step === 'reweigh')
                {{-- Bug ditemukan & diperbaiki (2026-09-02, sweep menyeluruh): border-warning-500
                     & bg-warning-50 tidak ada di compiled CSS Filament (lihat catatan
                     panjang di AdminPanelProvider::renderHook()) -- diganti inline style. --}}
                <div class="rounded-lg border-2 p-4 space-y-3" style="border-color: rgb(var(--warning-500)); background-color: rgb(var(--warning-50));">
                    <p class="text-sm font-medium">
                        Partial pick — cage sisa ({{ $this->scannedPick?->cage->jumlah_dus_sisa - $dusAktual }} dus) wajib ditimbang ulang.
                    </p>
                    <label class="block text-sm font-medium">Berat kotor (gross) sisa cage — kg</label>
                    <input
                        type="number"
                        step="0.01"
                        wire:model="grossBaru"
                        class="fi-input block w-full rounded-lg border-gray-300 text-lg font-mono"
                    >
                    <div class="flex gap-2">
                        <x-filament::button wire:click="confirmReweigh" color="warning">
                            Simpan Hasil Timbang Ulang
                        </x-filament::button>
                        <x-filament::button wire:click="cancelReweigh" color="gray" outlined>
                            Batal
                        </x-filament::button>
                    </div>
                    @if ($message)
                        <p class="text-sm text-danger-600">{{ $message }}</p>
                    @endif
                </div>
            @endif

            {{-- Sisa pick list yang belum discan --}}
            <div>
                <h3 class="text-base font-semibold mb-3">Belum Discan ({{ $this->pendingPicks->count() }})</h3>
                @if ($this->pendingPicks->isEmpty())
                    <p class="text-sm text-gray-500">Semua baris pick list sudah discan.</p>
                @else
                    <div class="overflow-x-auto rounded-lg border border-gray-200">
                        <table class="w-full text-sm">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-2 text-left font-medium">Cage ID</th>
                                    <th class="px-4 py-2 text-left font-medium">SKU</th>
                                    <th class="px-4 py-2 text-left font-medium">Lokasi</th>
                                    <th class="px-4 py-2 text-left font-medium">Dus Rencana</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                @foreach ($this->pendingPicks as $p)
                                    <tr>
                                        <td class="px-4 py-2 font-mono">{{ $p->cage->cage_id }}</td>
                                        <td class="px-4 py-2">{{ $p->cage->product->kode }}</td>
                                        <td class="px-4 py-2">{{ $p->cage->location?->kode ?? '—' }}</td>
                                        <td class="px-4 py-2">{{ $p->dus_rencana }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            {{-- Riwayat pick sesi ini --}}
            @if ($recentPicks->isNotEmpty())
                <div>
                    <h3 class="text-base font-semibold mb-3">Berhasil Dipick Sesi Ini</h3>
                    <div class="overflow-x-auto rounded-lg border border-gray-200">
                        <table class="w-full text-sm">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-2 text-left font-medium">Cage ID</th>
                                    <th class="px-4 py-2 text-left font-medium">Dus Aktual</th>
                                    <th class="px-4 py-2 text-left font-medium">Net Kg Keluar</th>
                                    <th class="px-4 py-2 text-left font-medium">Jam</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                @foreach ($recentPicks as $row)
                                    <tr>
                                        <td class="px-4 py-2 font-mono">{{ $row['cage']->cage_id }}</td>
                                        <td class="px-4 py-2">{{ $row['pick']->dus_aktual }}</td>
                                        <td class="px-4 py-2">{{ $row['pick']->net_kg_keluar }}</td>
                                        <td class="px-4 py-2">{{ $row['at']->format('H:i:s') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        @else
            <p class="text-sm text-gray-500">Pilih Outbound Order dulu untuk mulai scan pick.</p>
        @endif
    </div>
</x-filament-panels::page>
