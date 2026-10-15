<x-filament-panels::page>
    <div class="space-y-6">
        {{--
            Redesign (2026-09-03) -- dropdown "Pilih Outbound Order" (yang
            nampilin nomor order + NAMA CUSTOMER semua order aktif ke siapa
            pun buka layar ini, termasuk Forklift Driver) dihapus. Scan
            barcode cage sekarang jadi langkah pertama & satu-satunya --
            lihat App\Filament\Pages\ScanPick untuk alasan lengkap & cara
            sistem mencari pick list yang cocok sendiri.
        --}}
        @if ($this->scannedPick)
            {{-- Info cage yang sedang diproses --}}
            <div class="rounded-lg border border-gray-200 p-4 bg-gray-50">
                <h2 class="text-base font-semibold">{{ $this->pickBlockReason ? 'Pengambilan tidak diizinkan' : 'Cage yang dipindai' }}</h2>
                <div class="font-mono text-lg font-bold">{{ $this->scannedPick->cage->cage_id }}</div>
                <div class="text-sm">{{ $this->scannedPick->cage->product->kode }} — rencana {{ $this->scannedPick->dus_rencana }} dus, sisa di cage {{ $this->scannedPick->cage->jumlah_dus_sisa }} dus</div>
                @include('filament.partials.cage-expiry', ['cage' => $this->scannedPick->cage])
                @if ($this->pickBlockReason)
                    <p role="alert" class="mt-3 text-sm font-medium" style="color: rgb(var(--danger-700));">{{ $this->pickBlockReason }}</p>
                @endif
                <x-filament::button wire:click="cancelScan" color="gray" outlined class="mt-3">
                    Batal dan pindai ulang
                </x-filament::button>
            </div>
        @endif

        @if ($step === 'cage')
            <x-barcode-scan-input
                label="Pindai barcode/QR cage"
                :status="$status"
                :message="$message"
            />
        @elseif ($step === 'disambiguate')
            {{--
                Kasus langka: cage yang discan cocok ke lebih dari satu
                order yang belum discan sekaligus (lihat docblock
                App\Filament\Pages\ScanPick) -- cuma NOMOR ORDER yang
                ditampilkan, TIDAK ADA nama customer sama sekali di sini.
            --}}
            <div class="rounded-lg border-2 border-primary-500 wms-bg-primary-tint p-4 space-y-3">
                <p class="text-sm font-medium">
                    Cage ini ada di lebih dari satu pick list order yang masih aktif — pilih order yang sesuai dengan tugas Anda:
                </p>
                <div class="flex flex-wrap gap-2">
                    @foreach ($ambiguousPicks as $candidate)
                        <x-filament::button
                            wire:click="chooseAmbiguousPick({{ $candidate['pick_id'] }})"
                            color="gray"
                            outlined
                        >
                            {{ $candidate['order_no'] }}
                        </x-filament::button>
                    @endforeach
                </div>
            </div>
        @elseif ($step === 'confirm-dus')
            <div class="rounded-lg border-2 border-primary-500 wms-bg-primary-tint p-4 space-y-3">
                <label class="block text-sm font-medium">Jumlah dus aktual diambil</label>
                {{--
                    Audit sistematis (2026-09-08): class "fi-input" di sini
                    (dan di input reweigh di bawah) TIDAK PERNAH benar-benar
                    class Filament -- nama Filament yang asli untuk input
                    teks adalah "fi-fo-text-input" (dicek langsung ke
                    vendor/filament/forms/.../text-input.blade.php), jadi
                    "fi-input" sejak awal tidak melakukan apa-apa. Dampak
                    nyata: border-gray-300 di sini cuma nyetel WARNA border,
                    tanpa class "border" terpisah untuk LEBAR-nya, input ini
                    TIDAK PERNAH kelihatan ada garis tepi sama sekali.
                    Ditambahkan "border" (dikonfirmasi ada di compiled CSS)
                    + padding/shadow yang cocok dengan input Filament asli.
                --}}
                <input
                    type="number"
                    wire:model="dusAktual"
                    min="1"
                    max="{{ $this->scannedPick?->cage->jumlah_dus_sisa }}"
                    class="border block w-full rounded-lg border-gray-300 text-lg font-mono px-3 py-2 shadow-sm"
                >
                <x-filament::button wire:click="confirmDus" :disabled="$this->pickBlockReason !== null">
                    Konfirmasi Jumlah
                </x-filament::button>
                @if ($message && $message !== $this->pickBlockReason)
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
                    class="border block w-full rounded-lg border-gray-300 text-lg font-mono px-3 py-2 shadow-sm"
                >
                <div class="flex gap-2">
                    <x-filament::button wire:click="confirmReweigh" color="warning" :disabled="$this->pickBlockReason !== null">
                        Simpan Hasil Timbang Ulang
                    </x-filament::button>
                    <x-filament::button wire:click="cancelReweigh" color="gray" outlined>
                        Batal
                    </x-filament::button>
                </div>
                @if ($message && $message !== $this->pickBlockReason)
                    <p class="text-sm text-danger-600">{{ $message }}</p>
                @endif
            </div>
        @endif

        @if ($outboundOrderId)
            {{-- Sisa pick list yang belum discan, order yang barusan cocok --}}
            <div>
                <h3 class="text-base font-semibold mb-4">Menunggu Pengambilan ({{ $this->pendingPicks->count() }})</h3>
                @if ($this->pendingPicks->isEmpty())
                    <p class="text-sm text-gray-500">Semua pengambilan pada pick list sudah dikonfirmasi.</p>
                @else
                    <div class="overflow-x-auto rounded-lg border border-gray-200">
                        <table class="w-full text-sm wms-scan-table">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-2 text-left font-medium">Cage ID</th>
                                    <th class="px-4 py-2 text-left font-medium">SKU</th>
                                    <th class="px-4 py-2 text-left font-medium">Lokasi</th>
                                    <th class="px-4 py-2 text-left font-medium">Dus Rencana</th>
                                    <th class="px-4 py-2 text-left font-medium">Expiry dan Kondisi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                @foreach ($this->pendingPicks as $p)
                                    <tr>
                                        <td class="px-4 py-2 font-mono wms-operational-code">{{ $p->cage->cage_id }}</td>
                                        <td class="px-4 py-2 wms-operational-code">{{ $p->cage->product->kode }}</td>
                                        <td class="px-4 py-2 wms-operational-code">{{ $p->cage->location?->kode ?? '—' }}</td>
                                        <td class="px-4 py-2">{{ $p->dus_rencana }}</td>
                                        <td class="px-4 py-2">@include('filament.partials.cage-expiry', ['cage' => $p->cage])</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @else
            {{--
                Review 2 O6 (2026-09-07): pick list lintas order sekarang
                kelihatan SEBELUM scan apa pun (spec §7.4) -- lihat
                App\Filament\Pages\ScanPick::pendingPicksQueue() untuk
                kenapa TIDAK ada nama customer/no. order di sini (beda
                dari tabel "Belum Discan" di atas yang sudah tahu 1 order
                spesifik).
            --}}
            <div>
                <h3 class="text-base font-semibold mb-4">Pick List — Menunggu Pengambilan ({{ $this->pendingPicksQueue->count() }})</h3>
                @if ($this->pendingPicksQueue->isEmpty())
                    <p class="text-sm text-gray-500">Tidak ada pick list yang menunggu saat ini.</p>
                @else
                    <div class="overflow-x-auto rounded-lg border border-gray-200">
                        <table class="w-full text-sm wms-scan-table">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-2 text-left font-medium">Cage ID</th>
                                    <th class="px-4 py-2 text-left font-medium">SKU</th>
                                    <th class="px-4 py-2 text-left font-medium">Lokasi</th>
                                    <th class="px-4 py-2 text-left font-medium">Dus Rencana</th>
                                    <th class="px-4 py-2 text-left font-medium">Expiry dan Kondisi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                @foreach ($this->pendingPicksQueue as $p)
                                    <tr>
                                        <td class="px-4 py-2 font-mono wms-operational-code">{{ $p->cage->cage_id }}</td>
                                        <td class="px-4 py-2 wms-operational-code">{{ $p->cage->product->kode }}</td>
                                        <td class="px-4 py-2 wms-operational-code">{{ $p->cage->location?->kode ?? '—' }}</td>
                                        <td class="px-4 py-2">{{ $p->dus_rencana }}</td>
                                        <td class="px-4 py-2">@include('filament.partials.cage-expiry', ['cage' => $p->cage])</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                <p class="text-sm text-gray-500 mt-3">Periksa expiry dan kondisi sebelum mengambil cage. Cage kedaluwarsa, Hold, atau Damaged tidak boleh diambil. Pindai cage yang memenuhi syarat untuk konfirmasi.</p>
            </div>
        @endif

        {{-- Riwayat pick sesi ini --}}
        @if ($recentPicks->isNotEmpty())
            <div>
                <h3 class="text-base font-semibold mb-4">Berhasil Diambil Sesi Ini</h3>
                <div class="overflow-x-auto rounded-lg border border-gray-200">
                    <table class="w-full text-sm wms-scan-table">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-2 text-left font-medium">Cage ID</th>
                                <th class="px-4 py-2 text-left font-medium">Dus Aktual</th>
                                <th class="px-4 py-2 text-left font-medium">Berat Keluar (kg)</th>
                                <th class="px-4 py-2 text-left font-medium">Jam</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            @foreach ($recentPicks as $row)
                                <tr>
                                    <td class="px-4 py-2 font-mono wms-operational-code">{{ $row['cage']->cage_id }}</td>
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
    </div>
</x-filament-panels::page>
