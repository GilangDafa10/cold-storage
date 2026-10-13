<x-filament-panels::page>
    <div class="space-y-6">
        <x-inbound-tabs active="putaway" />

        {{-- Info cage yang sedang diproses --}}
        @if ($this->scannedCage)
            {{-- Bug ditemukan & diperbaiki (2026-09-02, sweep menyeluruh):
                 warna di sini SEBELUMNYA pakai class Tailwind literal
                 (bg-primary-50, ring-primary-200, text-primary-700, dst)
                 yang TERNYATA tidak pernah render -- project ini TIDAK
                 punya build Tailwind sendiri yang men-scan blade file kita
                 (`->colors()` Filament cuma inject CSS variable, BUKAN
                 men-generate utility class baru ke CSS bundle bawaan
                 Filament yang di-compile dari SOURCE FILAMENT SENDIRI,
                 bukan dari blade kita). Class Tailwind literal yang
                 kebetulan SAMA dengan yang dipakai Filament sendiri di
                 komponennya (mis. bg-white, ring-gray-200, rounded-xl)
                 tetap kepakai (ikut nebeng ada di bundle-nya), tapi
                 kombinasi warna semantik + shade yang jarang dipakai
                 Filament sendiri (primary/success/warning/danger + angka)
                 SILENT NO-OP -- HTML-nya ada, CSS-nya tidak, jadi kelihatan
                 seperti warna default/hitam biasa. Diganti ke inline style
                 pakai CSS variable yang Filament SUNGGUHAN selalu inject
                 (`--primary-500` dkk, lihat App\Providers\Filament\AdminPanelProvider::colors()),
                 dijamin selalu render apa pun isi compiled CSS bundle-nya.
                 `dark:` variant sekalian dihapus di seluruh file ini --
                 sudah tidak relevan sejak ->darkMode(false). --}}
            <div class="wms-animate-in rounded-xl p-4 ring-1" style="background-color: rgb(var(--primary-50)); --tw-ring-color: rgb(var(--primary-200));">
                {{-- Audit sistematis (2026-09-08): uppercase & tracking-wide TIDAK ADA di compiled CSS -- diganti inline style. --}}
                <div class="flex items-center gap-1.5 text-xs font-medium" style="color: rgb(var(--primary-700)); text-transform: uppercase; letter-spacing: 0.05em;">
                    <x-heroicon-o-archive-box class="h-4 w-4" />
                    Sedang Diproses
                </div>
                <div class="mt-1 font-mono text-lg font-bold">{{ $this->scannedCage->cage_id }}</div>
                <div class="text-sm text-gray-600">{{ $this->scannedCage->product->kode }} — {{ $this->scannedCage->product->deskripsi }} ({{ $this->scannedCage->jumlah_dus_awal }} dus)</div>
                @if ($this->suggestedLocation)
                    <div class="mt-2 flex items-center gap-1.5 text-sm">
                        <x-heroicon-o-map-pin class="h-4 w-4" style="color: rgb(var(--primary-600));" />
                        Lokasi disarankan: <span class="font-semibold">{{ $this->suggestedLocation->kode }}</span>
                    </div>
                @endif
            </div>
        @endif

        {{-- Scan input, sembunyi saat step confirm-reason (butuh pilihan alasan, bukan scan) --}}
        @if ($step !== 'confirm-reason')
            <div class="wms-animate-in rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200">
                <x-barcode-scan-input
                    :label="$step === 'cage' ? 'Pindai barcode/QR cage' : 'Pindai / ketik barcode/QR lokasi'"
                    :status="$status"
                    :message="$message"
                />
            </div>

            {{-- Revisi B2 (spek 4.4/5.4): selain scan, driver bisa MEMILIH
                 lokasi dari daftar kamar & level yang masih tersedia (tombol
                 besar untuk layar mobile/sarung tangan). Semua lewat
                 pickLocation() -> handleLocationScan(): aturan blocked/
                 penuh/alasan-bila-bukan-saran TETAP satu jalur. Warna/
                 ukuran pakai inline style (class Tailwind sembarang tidak
                 ada di CSS bundle, lihat komentar di atas). --}}
            @if ($step === 'location')
                <div class="wms-animate-in rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200" data-testid="pilih-lokasi">
                    <p class="flex items-center gap-2 font-medium" style="margin-bottom: 0.75rem;">
                        <x-heroicon-o-map-pin class="h-5 w-5" style="color: rgb(var(--primary-600));" />
                        Atau pilih lokasi tersedia
                    </p>

                    @if (count($this->availableChambers) > 1)
                        <div style="display: flex; flex-wrap: wrap; gap: 0.5rem; margin-bottom: 1rem;">
                            @foreach (array_merge([null], $this->availableChambers) as $kamar)
                                <button
                                    type="button"
                                    wire:key="kamar-{{ $kamar ?? 'semua' }}"
                                    wire:click="setKamarFilter({{ $kamar === null ? 'null' : "'".$kamar."'" }})"
                                    style="min-height: 2.75rem; padding: 0 1rem; border-radius: 9999px; font-size: 0.9rem; font-weight: 600; border: 1px solid rgb(var(--primary-500)); {{ $kamarFilter === $kamar ? 'background-color: rgb(var(--primary-600)); color: #fff;' : 'background-color: #fff; color: rgb(var(--primary-700));' }}"
                                >
                                    {{ $kamar === null ? 'Semua kamar' : 'Kamar '.$kamar }}
                                </button>
                            @endforeach
                        </div>
                    @endif

                    @if ($this->availableLocations->isEmpty())
                        <p class="text-sm text-gray-500">Tidak ada lokasi tersedia{{ $kamarFilter ? ' di kamar '.$kamarFilter : '' }}.</p>
                    @else
                        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(8.5rem, 1fr)); gap: 0.75rem;">
                            @foreach ($this->availableLocations as $lokasi)
                                @php($disarankan = $lokasi->id === $suggestedLocationId)
                                <button
                                    type="button"
                                    wire:key="lokasi-{{ $lokasi->id }}"
                                    wire:click="pickLocation({{ $lokasi->id }})"
                                    wire:loading.attr="disabled"
                                    style="min-height: 4.25rem; padding: 0.5rem; border-radius: 0.75rem; text-align: center; cursor: pointer; {{ $disarankan ? 'border: 2px solid rgb(var(--primary-600)); background-color: rgb(var(--primary-50));' : 'border: 1px solid rgb(var(--gray-300, 209 213 219)); background-color: #fff;' }}"
                                >
                                    <div class="font-mono" style="font-size: 1.15rem; font-weight: 700;">{{ $lokasi->kode }}</div>
                                    <div style="font-size: 0.75rem; color: #555;">
                                        @if ($disarankan)
                                            <span style="color: rgb(var(--primary-700)); font-weight: 600;">★ Disarankan · </span>
                                        @endif
                                        {{ $lokasi->sisaKapasitas($lokasi->cages_count) === null ? 'Tidak dibatasi' : 'Sisa '.$lokasi->sisaKapasitas($lokasi->cages_count) }}
                                    </div>
                                </button>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endif
        @else
            <div class="wms-animate-in rounded-xl border-2 p-4" style="border-color: rgb(var(--warning-400)); background-color: rgb(var(--warning-50));">
                {{-- Audit sistematis (2026-09-08): mb-3 & mt-0.5 TIDAK ADA di compiled CSS -- diganti mb-4 + inline style. --}}
                <div class="mb-4 flex items-start gap-2">
                    <x-heroicon-o-exclamation-triangle class="h-5 w-5 shrink-0" style="color: rgb(var(--warning-600)); margin-top: 0.125rem;" />
                    <p class="text-sm font-medium">
                        Lokasi <span class="font-mono">{{ $this->scannedLocation?->kode }}</span> berbeda dari saran
                        <span class="font-mono">{{ $this->suggestedLocation?->kode ?? '—' }}</span>. Pilih alasan:
                    </p>
                </div>

                {{-- Highlight opsi terpilih pakai CSS murni (:has selector,
                     tidak butuh JS/Alpine tambahan) -- didaftarkan sekali
                     di AdminPanelProvider::renderHook() sebagai
                     `.wms-reason-option`, dipakai di sini. --}}
                <div class="space-y-2">
                    @foreach (\App\Filament\Pages\ScanPutaway::REASON_LABELS as $value => $label)
                        <label class="wms-reason-option flex cursor-pointer items-center gap-3 rounded-lg border border-gray-200 bg-white p-3 transition">
                            <input type="radio" wire:model="reason" value="{{ $value }}" style="accent-color: rgb(var(--warning-600));">
                            <span class="text-sm font-medium">{{ $label }}</span>
                        </label>
                    @endforeach
                </div>

                {{-- Audit sistematis (2026-09-08): mt-4 TIDAK ADA di compiled CSS -- diganti inline style. --}}
                <div class="flex gap-2" style="margin-top: 1rem;">
                    <x-filament::button wire:click="confirmReason" color="warning" icon="heroicon-o-check">
                        Simpan dengan Alasan Ini
                    </x-filament::button>
                    <x-filament::button wire:click="cancelReason" color="gray" outlined icon="heroicon-o-arrow-uturn-left">
                        Batal, Pilih Lokasi Lain
                    </x-filament::button>
                </div>
            </div>
        @endif

        {{-- Daftar cage menunggu putaway + saran lokasi (prd.md §5.3 poin 1) --}}
        <div class="wms-animate-in rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200">
            <p class="mb-4 flex items-center gap-2 font-medium">
                <x-heroicon-o-clock class="h-5 w-5" style="color: rgb(var(--warning-500));" />
                Menunggu Peletakan ({{ $this->pendingCages->count() }})
            </p>
            @if ($this->pendingCages->isEmpty())
                <p class="text-sm text-gray-500">Tidak ada cage yang menunggu peletakan.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200">
                                <th class="py-2 text-left font-medium text-gray-500">Cage ID</th>
                                <th class="py-2 text-left font-medium text-gray-500">SKU</th>
                                <th class="py-2 text-left font-medium text-gray-500">Tgl Masuk</th>
                                <th class="py-2 text-left font-medium text-gray-500">Lokasi Disarankan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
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
            <div class="wms-animate-in rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200">
                <p class="mb-4 flex items-center gap-2 font-medium">
                    <x-heroicon-o-check-circle class="h-5 w-5" style="color: rgb(var(--success-500));" />
                    Berhasil Diletakkan Sesi Ini
                </p>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200">
                                <th class="py-2 text-left font-medium text-gray-500">Cage ID</th>
                                <th class="py-2 text-left font-medium text-gray-500">Lokasi</th>
                                <th class="py-2 text-left font-medium text-gray-500">Alasan Override</th>
                                <th class="py-2 text-left font-medium text-gray-500">Jam</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            @foreach ($recentPutaways as $row)
                                <tr>
                                    {{-- Review 2 Y10 (2026-09-07): dulu teks
                                         biasa -- tidak ada cara cepat
                                         verifikasi hasil scan, harus pindah
                                         menu & cari cage-nya manual lagi. --}}
                                    <td class="py-2 font-mono">
                                        <a href="{{ \App\Filament\Resources\CageResource::getUrl('view', ['record' => $row['cage']]) }}" target="_blank" class="text-primary-600 wms-hover-underline">
                                            {{ $row['cage']->cage_id }}
                                        </a>
                                    </td>
                                    <td class="py-2">{{ $row['location']->kode }}</td>
                                    {{-- Review 2 Y1: kode mentah (mis. "lokasi_penuh")
                                         diganti label manusiawi lewat satu
                                         sumber (ScanPutaway::REASON_LABELS). --}}
                                    <td class="py-2">{{ $row['reason'] ? (\App\Filament\Pages\ScanPutaway::REASON_LABELS[$row['reason']] ?? $row['reason']) : '—' }}</td>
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
