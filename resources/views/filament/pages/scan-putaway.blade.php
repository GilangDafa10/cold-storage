<x-filament-panels::page>
    <div class="space-y-6">
        {{-- Info cage yang sedang diproses --}}
        @if ($this->scannedCage)
            <div class="wms-animate-in rounded-xl bg-primary-50 p-4 ring-1 ring-primary-200 dark:bg-primary-900/20 dark:ring-primary-800">
                <div class="flex items-center gap-1.5 text-xs font-medium uppercase tracking-wide text-primary-700 dark:text-primary-400">
                    <x-heroicon-o-archive-box class="h-4 w-4" />
                    Sedang Diproses
                </div>
                <div class="mt-1 font-mono text-lg font-bold">{{ $this->scannedCage->cage_id }}</div>
                <div class="text-sm text-gray-600 dark:text-gray-400">{{ $this->scannedCage->product->kode }} — {{ $this->scannedCage->product->deskripsi }} ({{ $this->scannedCage->jumlah_dus_awal }} dus)</div>
                @if ($this->suggestedLocation)
                    <div class="mt-2 flex items-center gap-1.5 text-sm">
                        <x-heroicon-o-map-pin class="h-4 w-4 text-primary-600" />
                        Lokasi disarankan: <span class="font-semibold">{{ $this->suggestedLocation->kode }}</span>
                    </div>
                @endif
            </div>
        @endif

        {{-- Scan input, sembunyi saat step confirm-reason (butuh pilihan alasan, bukan scan) --}}
        @if ($step !== 'confirm-reason')
            <div class="wms-animate-in rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                <x-barcode-scan-input
                    :label="$step === 'cage' ? 'Scan barcode/QR cage' : 'Scan / ketik barcode/QR lokasi'"
                    :status="$status"
                    :message="$message"
                />
            </div>
        @else
            <div class="wms-animate-in rounded-xl border-2 border-warning-400 bg-warning-50 p-4 dark:bg-warning-900/20">
                <div class="mb-3 flex items-start gap-2">
                    <x-heroicon-o-exclamation-triangle class="mt-0.5 h-5 w-5 shrink-0 text-warning-600" />
                    <p class="text-sm font-medium">
                        Lokasi <span class="font-mono">{{ $this->scannedLocation?->kode }}</span> berbeda dari saran
                        <span class="font-mono">{{ $this->suggestedLocation?->kode ?? '—' }}</span>. Pilih alasan:
                    </p>
                </div>

                <div class="space-y-2">
                    @foreach (['lokasi_penuh' => 'Lokasi penuh', 'rusak' => 'Rusak', 'lainnya' => 'Lainnya'] as $value => $label)
                        <label class="flex cursor-pointer items-center gap-3 rounded-lg border border-gray-200 bg-white p-3 transition hover:border-warning-400 has-[:checked]:border-warning-500 has-[:checked]:bg-warning-100 dark:border-gray-700 dark:bg-gray-800 dark:has-[:checked]:bg-warning-900/40">
                            <input type="radio" wire:model="reason" value="{{ $value }}" class="text-warning-600 focus:ring-warning-500">
                            <span class="text-sm font-medium">{{ $label }}</span>
                        </label>
                    @endforeach
                </div>

                <div class="mt-4 flex gap-2">
                    <x-filament::button wire:click="confirmReason" color="warning" icon="heroicon-o-check">
                        Simpan dengan Alasan Ini
                    </x-filament::button>
                    <x-filament::button wire:click="cancelReason" color="gray" outlined icon="heroicon-o-arrow-uturn-left">
                        Batal, Scan Lokasi Lain
                    </x-filament::button>
                </div>
            </div>
        @endif

        {{-- Daftar cage menunggu putaway + saran lokasi (prd.md §5.3 poin 1) --}}
        <div class="wms-animate-in rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
            <p class="mb-3 flex items-center gap-2 font-medium">
                <x-heroicon-o-clock class="h-5 w-5 text-warning-500" />
                Menunggu Putaway ({{ $this->pendingCages->count() }})
            </p>
            @if ($this->pendingCages->isEmpty())
                <p class="text-sm text-gray-500 dark:text-gray-400">Tidak ada cage yang menunggu putaway.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 dark:border-gray-700">
                                <th class="py-2 text-left font-medium text-gray-500 dark:text-gray-400">Cage ID</th>
                                <th class="py-2 text-left font-medium text-gray-500 dark:text-gray-400">SKU</th>
                                <th class="py-2 text-left font-medium text-gray-500 dark:text-gray-400">Tgl Masuk</th>
                                <th class="py-2 text-left font-medium text-gray-500 dark:text-gray-400">Lokasi Disarankan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                            @foreach ($this->pendingCages as $row)
                                <tr>
                                    <td class="py-2 font-mono">{{ $row['cage']->cage_id }}</td>
                                    <td class="py-2">{{ $row['cage']->product->kode }}</td>
                                    {{-- Review #1 3.1: samakan ke d/m/Y, konvensi mayoritas di Invoice/Laporan Outbound/PDF cetak. --}}
                                    <td class="py-2">{{ $row['cage']->tgl_masuk->format('d/m/Y') }}</td>
                                    <td class="py-2">{{ $row['suggested']?->kode ?? '— (tidak ada lokasi kosong)' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        {{-- Riwayat putaway sesi ini --}}
        @if ($recentPutaways->isNotEmpty())
            <div class="wms-animate-in rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                <p class="mb-3 flex items-center gap-2 font-medium">
                    <x-heroicon-o-check-circle class="h-5 w-5 text-success-500" />
                    Berhasil Di-Putaway Sesi Ini
                </p>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 dark:border-gray-700">
                                <th class="py-2 text-left font-medium text-gray-500 dark:text-gray-400">Cage ID</th>
                                <th class="py-2 text-left font-medium text-gray-500 dark:text-gray-400">Lokasi</th>
                                <th class="py-2 text-left font-medium text-gray-500 dark:text-gray-400">Alasan Override</th>
                                <th class="py-2 text-left font-medium text-gray-500 dark:text-gray-400">Jam</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                            @foreach ($recentPutaways as $row)
                                <tr>
                                    <td class="py-2 font-mono">{{ $row['cage']->cage_id }}</td>
                                    <td class="py-2">{{ $row['location']->kode }}</td>
                                    <td class="py-2">{{ $row['reason'] ?? '—' }}</td>
                                    <td class="py-2">{{ $row['at']->format('H:i:s') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
</x-filament-panels::page>
