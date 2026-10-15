<x-filament-panels::page>
    <div class="space-y-6">
        <x-barcode-scan-input
            label="Pindai barcode/QR cage di pintu keluar"
            :status="$status"
            :message="$message"
        />

        {{-- Review 3 S15 (2026-09-08): antrian cage yang siap gate-out --
             pola sama persis dengan "Menunggu Putaway" di Scan Putaway &
             "Pick List — Menunggu Discan" di Scan Pick, supaya petugas
             gate juga punya cara melihat apa yang seharusnya keluar hari
             ini, bukan cuma kotak scan kosong. --}}
        <div class="wms-animate-in rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200">
            <p class="mb-4 flex items-center gap-2 font-medium">
                <x-heroicon-o-clock class="h-5 w-5" style="color: rgb(var(--warning-500));" />
                Menunggu Konfirmasi Keluar Gudang ({{ $this->pendingGateOuts->count() }})
            </p>
            @if ($this->pendingGateOuts->isEmpty())
                <p class="text-sm text-gray-500">Tidak ada cage yang menunggu keluar gudang.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200">
                                <th class="py-2 text-left font-medium text-gray-500">Cage ID</th>
                                <th class="py-2 text-left font-medium text-gray-500">SKU</th>
                                <th class="py-2 text-left font-medium text-gray-500">Pelanggan</th>
                                <th class="py-2 text-left font-medium text-gray-500">No. Outbound Order</th>
                                <th class="py-2 text-left font-medium text-gray-500">Diambil Jam</th>
                                <th class="py-2 text-left font-medium text-gray-500">Expiry</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            @foreach ($this->pendingGateOuts as $pick)
                                <tr>
                                    <td class="py-2 font-mono">{{ $pick->cage->cage_id }}</td>
                                    <td class="py-2">{{ $pick->cage->product->kode }}</td>
                                    <td class="py-2">{{ $pick->cage->customer->nama }}</td>
                                    <td class="py-2">{{ $pick->outboundOrder->no }}</td>
                                    <td class="py-2">{{ $pick->picked_at->format('H:i:s') }}</td>
                                    <td class="py-2">@include('filament.partials.cage-expiry', ['cage' => $pick->cage])</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @if ($recentGateOuts->isNotEmpty())
            <div>
                {{-- Audit sistematis (2026-09-08): mb-3 TIDAK ADA di compiled CSS -- diganti mb-4. --}}
                <h3 class="text-base font-semibold mb-4">Berhasil Keluar Gudang Sesi Ini</h3>
                <div class="overflow-x-auto rounded-lg border border-gray-200">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-2 text-left font-medium">Cage ID</th>
                                <th class="px-4 py-2 text-left font-medium">SKU</th>
                                <th class="px-4 py-2 text-left font-medium">Pelanggan</th>
                                <th class="px-4 py-2 text-left font-medium">Jam</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            @foreach ($recentGateOuts as $row)
                                <tr>
                                    <td class="px-4 py-2 font-mono">{{ $row['cage']->cage_id }}</td>
                                    <td class="px-4 py-2">{{ $row['cage']->product->kode }}</td>
                                    <td class="px-4 py-2">{{ $row['cage']->customer->nama }}</td>
                                    <td class="px-4 py-2">{{ $row['at']->format('H:i:s') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
</x-filament-panels::page>
