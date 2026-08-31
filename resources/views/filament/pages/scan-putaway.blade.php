<x-filament-panels::page>
    <div class="space-y-6">
        {{-- Info cage yang sedang diproses --}}
        @if ($this->scannedCage)
            <div class="rounded-lg border border-gray-200 dark:border-gray-700 p-4 bg-gray-50 dark:bg-gray-800">
                <div class="text-sm text-gray-500 dark:text-gray-400">Sedang diproses</div>
                <div class="font-mono text-lg font-bold">{{ $this->scannedCage->cage_id }}</div>
                <div class="text-sm">{{ $this->scannedCage->product->kode }} — {{ $this->scannedCage->product->deskripsi }} ({{ $this->scannedCage->jumlah_dus_awal }} dus)</div>
                @if ($this->suggestedLocation)
                    <div class="text-sm mt-1">
                        Lokasi disarankan:
                        <span class="font-semibold">{{ $this->suggestedLocation->kode }}</span>
                    </div>
                @endif
            </div>
        @endif

        {{-- Scan input, sembunyi saat step confirm-reason (butuh pilihan alasan, bukan scan) --}}
        @if ($step !== 'confirm-reason')
            <x-barcode-scan-input
                :label="$step === 'cage' ? 'Scan barcode/QR cage' : 'Scan / ketik barcode/QR lokasi'"
                :status="$status"
                :message="$message"
            />
        @else
            <div class="rounded-lg border-2 border-amber-500 bg-amber-50 dark:bg-amber-900/30 p-4">
                <p class="text-sm font-medium mb-3">
                    Lokasi <span class="font-mono">{{ $this->scannedLocation?->kode }}</span> berbeda dari saran
                    <span class="font-mono">{{ $this->suggestedLocation?->kode ?? '—' }}</span>. Pilih alasan:
                </p>

                <div class="space-y-2">
                    @foreach (['lokasi_penuh' => 'Lokasi penuh', 'rusak' => 'Rusak', 'lainnya' => 'Lainnya'] as $value => $label)
                        <label class="flex items-center gap-2">
                            <input type="radio" wire:model="reason" value="{{ $value }}">
                            {{ $label }}
                        </label>
                    @endforeach
                </div>

                <div class="flex gap-2 mt-4">
                    <x-filament::button wire:click="confirmReason" color="warning">
                        Simpan dengan Alasan Ini
                    </x-filament::button>
                    <x-filament::button wire:click="cancelReason" color="gray" outlined>
                        Batal, Scan Lokasi Lain
                    </x-filament::button>
                </div>
            </div>
        @endif

        {{-- Daftar cage menunggu putaway + saran lokasi (prd.md §5.3 poin 1) --}}
        <div>
            <h3 class="text-base font-semibold mb-3">Menunggu Putaway ({{ $this->pendingCages->count() }})</h3>
            @if ($this->pendingCages->isEmpty())
                <p class="text-sm text-gray-500">Tidak ada cage yang menunggu putaway.</p>
            @else
                <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 dark:bg-gray-800">
                            <tr>
                                <th class="px-4 py-2 text-left font-medium">Cage ID</th>
                                <th class="px-4 py-2 text-left font-medium">SKU</th>
                                <th class="px-4 py-2 text-left font-medium">Tgl Masuk</th>
                                <th class="px-4 py-2 text-left font-medium">Lokasi Disarankan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                            @foreach ($this->pendingCages as $row)
                                <tr>
                                    <td class="px-4 py-2 font-mono">{{ $row['cage']->cage_id }}</td>
                                    <td class="px-4 py-2">{{ $row['cage']->product->kode }}</td>
                                    {{-- Review #1 3.1: samakan ke d/m/Y, konvensi mayoritas di Invoice/Laporan Outbound/PDF cetak. --}}
                                    <td class="px-4 py-2">{{ $row['cage']->tgl_masuk->format('d/m/Y') }}</td>
                                    <td class="px-4 py-2">{{ $row['suggested']?->kode ?? '— (tidak ada lokasi kosong)' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        {{-- Riwayat putaway sesi ini --}}
        @if ($recentPutaways->isNotEmpty())
            <div>
                <h3 class="text-base font-semibold mb-3">Berhasil Di-Putaway Sesi Ini</h3>
                <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 dark:bg-gray-800">
                            <tr>
                                <th class="px-4 py-2 text-left font-medium">Cage ID</th>
                                <th class="px-4 py-2 text-left font-medium">Lokasi</th>
                                <th class="px-4 py-2 text-left font-medium">Alasan Override</th>
                                <th class="px-4 py-2 text-left font-medium">Jam</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                            @foreach ($recentPutaways as $row)
                                <tr>
                                    <td class="px-4 py-2 font-mono">{{ $row['cage']->cage_id }}</td>
                                    <td class="px-4 py-2">{{ $row['location']->kode }}</td>
                                    <td class="px-4 py-2">{{ $row['reason'] ?? '—' }}</td>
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
