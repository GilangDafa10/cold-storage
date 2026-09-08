<x-filament-panels::page>
    <div class="space-y-6">
        <x-barcode-scan-input
            label="Scan barcode/QR cage di pintu keluar"
            :status="$status"
            :message="$message"
        />

        @if ($recentGateOuts->isNotEmpty())
            <div>
                {{-- Audit sistematis (2026-09-08): mb-3 TIDAK ADA di compiled CSS -- diganti mb-4. --}}
                <h3 class="text-base font-semibold mb-4">Berhasil Gate-Out Sesi Ini</h3>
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
