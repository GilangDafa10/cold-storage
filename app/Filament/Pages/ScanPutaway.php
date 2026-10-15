<?php

namespace App\Filament\Pages;

use App\CageStatus;
use App\Models\Cage;
use App\Models\Location;
use App\Services\ActivityLogger;
use App\Services\CageCodeGenerator;
use App\Services\CageLookupService;
use App\Services\LocationSuggestionService;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;

/**
 * Layar Scan Putaway (screen 12, prd.md §5.3) — mobile, dipakai driver
 * forklift. Alur: scan barcode cage -> sistem tampilkan lokasi disarankan
 * -> scan/pilih barcode lokasi -> kalau beda dari saran, wajib isi alasan
 * -> simpan -> status cage PENDING -> STORED.
 *
 * Pakai komponen shared <x-barcode-scan-input> dari Fase 0 (satu input
 * dipakai bergantian untuk scan cage lalu scan lokasi, sesuai step -- lihat
 * kontrak method scan() di komponen tsb).
 */
class ScanPutaway extends Page
{
    protected array $extraBodyAttributes = ['class' => 'wms-inbound-screen wms-putaway-screen'];

    protected static ?string $navigationIcon = 'heroicon-o-qr-code';

    // Sidebar consolidation (2026-09-04) -- group "Putaway" digabung ke
    // "Inbound", lihat komentar lengkap di PutawayOverview.php.
    protected static ?string $navigationGroup = 'Inbound';

    protected static ?string $navigationLabel = 'Konfirmasi Peletakan';

    protected static ?string $title = 'Konfirmasi Peletakan';

    protected static string $view = 'filament.pages.scan-putaway';

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    /**
     * prd.md §4: Forklift Driver "HANYA" Scan Putaway & Scan Pick — juga
     * dibuka untuk Admin/Supervisor (lihat App\UserRole::canScanPutaway()).
     */
    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canScanPutaway() ?? false;
    }

    public function getSubheading(): string
    {
        return 'Pindai cage, lalu pindai atau pilih lokasi tujuan penyimpanan.';
    }

    /**
     * Review 2 Y1 (2026-09-07): satu-satunya sumber label alasan override
     * -- dulu cuma ada literal di blade (radio pilihan), tabel "Berhasil
     * Di-Putaway Sesi Ini" menampilkan kode mentahnya (`lokasi_penuh`)
     * apa adanya, bukan "Lokasi penuh". Dipakai di DUA tempat sekarang
     * (radio pilihan & tabel riwayat), satu sumber supaya tidak bisa
     * mencong lagi.
     */
    public const REASON_LABELS = [
        'lokasi_penuh' => 'Lokasi penuh',
        'rusak' => 'Rusak',
        'lainnya' => 'Lainnya',
    ];

    /** cage | location | confirm-reason */
    public string $step = 'cage';

    public ?int $scannedCageId = null;

    public ?int $suggestedLocationId = null;

    public ?int $scannedLocationId = null;

    public ?string $reason = null;

    /** Revisi B2: filter kamar untuk daftar pilihan lokasi (null = semua). */
    public ?string $kamarFilter = null;

    /** idle | success | error — prop untuk <x-barcode-scan-input> */
    public string $status = 'idle';

    public ?string $message = null;

    public Collection $recentPutaways;

    public function mount(): void
    {
        $this->recentPutaways = collect();
    }

    #[Computed]
    public function pendingCages(): Collection
    {
        return Cage::where('status', CageStatus::PENDING)
            ->with(['product', 'customer'])
            ->orderBy('tgl_masuk')
            ->limit(20)
            ->get()
            ->map(function (Cage $cage) {
                $suggestion = app(LocationSuggestionService::class)->suggest($cage);

                return [
                    'cage' => $cage,
                    'suggested' => $suggestion,
                ];
            });
    }

    #[Computed]
    public function scannedCage(): ?Cage
    {
        return $this->scannedCageId ? Cage::with(['product', 'customer'])->find($this->scannedCageId) : null;
    }

    #[Computed]
    public function suggestedLocation(): ?Location
    {
        return $this->suggestedLocationId ? Location::find($this->suggestedLocationId) : null;
    }

    /**
     * Revisi B2: lokasi yang bisa dipilih lewat tombol (bukan hanya scan) --
     * lokasi saran ditaruh paling depan. Tidak memuat lokasi blocked/penuh.
     */
    #[Computed]
    public function availableLocations(): Collection
    {
        $locations = app(LocationSuggestionService::class)->availableLocations($this->kamarFilter);

        return $locations->sortBy(fn (Location $l) => $l->id === $this->suggestedLocationId ? 0 : 1)->values();
    }

    #[Computed]
    public function availableChambers(): array
    {
        return app(LocationSuggestionService::class)->availableChambers();
    }

    public function setKamarFilter(?string $kamar): void
    {
        $this->kamarFilter = filled($kamar) ? $kamar : null;
    }

    /**
     * Revisi B2: pilih lokasi lewat tombol -- SATU jalur validasi dengan scan
     * (handleLocationScan), tanpa menyalin aturan blocked/penuh/alasan.
     * Hanya berlaku di step 'location' sehingga tap ganda tidak memproses dua kali.
     */
    public function pickLocation(int $locationId): void
    {
        if ($this->step !== 'location') {
            return;
        }

        $location = Location::find($locationId);

        if (! $location) {
            $this->feedback('error', 'Lokasi tidak ditemukan.');

            return;
        }

        $this->handleLocationScan($location->kode);
    }

    #[Computed]
    public function scannedLocation(): ?Location
    {
        return $this->scannedLocationId ? Location::find($this->scannedLocationId) : null;
    }

    /**
     * Kontrak wajib untuk <x-barcode-scan-input> (lihat komponen shared di
     * Fase 0) — method publik scan(string $value).
     */
    public function scan(string $value): void
    {
        $value = trim($value);

        if ($value === '') {
            return;
        }

        match ($this->step) {
            'cage' => $this->handleCageScan($value),
            'location' => $this->handleLocationScan($value),
            default => null, // step confirm-reason tidak pakai scan input
        };
    }

    protected function handleCageScan(string $value): void
    {
        // Revisi P0 Item 1 (2026-09-22): resolve lewat CageAsset (identitas
        // permanen), bukan langsung ke Cage lagi — lihat CageLookupService.
        $cage = app(CageLookupService::class)->resolveActiveCage($value);

        if (! $cage) {
            $this->feedback('error', 'Barcode cage tidak ditemukan.');

            return;
        }

        if ($cage->status !== CageStatus::PENDING) {
            $this->feedback('error', "Peletakan cage {$cage->cage_id} sudah dikonfirmasi (status: {$cage->status->label()}).");

            return;
        }

        $suggestion = app(LocationSuggestionService::class)->suggest($cage);

        $this->scannedCageId = $cage->id;
        $this->suggestedLocationId = $suggestion?->id;
        $this->step = 'location';

        $suggestionText = $suggestion ? "Lokasi disarankan: {$suggestion->kode}." : 'Tidak ada lokasi kosong tersedia — hubungi admin.';
        $this->feedback('success', "Cage {$cage->cage_id} ({$cage->product->kode}) ditemukan. {$suggestionText} Pindai atau pilih lokasi.");
    }

    protected function handleLocationScan(string $value): void
    {
        $location = Location::where('kode', $value)->first();

        if (! $location) {
            $this->feedback('error', 'Barcode lokasi tidak ditemukan.');

            return;
        }

        // Review #1 D-6: nilai kolom di-rename aktif/nonaktif -> normal/blocked
        // (lihat migration rename_location_status_values_to_normal_blocked).
        if ($location->status === 'blocked') {
            $this->feedback('error', "Lokasi {$location->kode} tidak dapat digunakan karena rusak atau sedang dalam perbaikan.");

            return;
        }

        $occupied = Cage::where('location_id', $location->id)->where('status', '!=', CageStatus::OUT)->count();

        if ($location->isFull($occupied)) {
            $this->feedback('error', "Lokasi {$location->kode} sudah penuh ({$occupied}/{$location->kapasitas}).");

            return;
        }

        $this->scannedLocationId = $location->id;

        if ($this->suggestedLocationId && $location->id === $this->suggestedLocationId) {
            $this->finalizePutaway(null);

            return;
        }

        // Lokasi aktual beda dari saran — wajib isi alasan sebelum simpan
        // (AGENTS-developer-A.md §4.5, prd.md §5.3 poin 3).
        $this->step = 'confirm-reason';
        $this->feedback('error', "Lokasi {$location->kode} berbeda dari saran ({$this->suggestedLocation?->kode}). Pilih alasan lalu simpan.");
    }

    public function confirmReason(): void
    {
        if (blank($this->reason)) {
            $this->feedback('error', 'Alasan wajib diisi kalau lokasi beda dari saran.');

            return;
        }

        $this->finalizePutaway($this->reason);
    }

    public function cancelReason(): void
    {
        // Batal pilih lokasi ini, kembali scan lokasi lain — cage yang
        // sudah discan tetap dipertahankan supaya driver tidak perlu
        // scan ulang cage-nya.
        $this->scannedLocationId = null;
        $this->reason = null;
        $this->step = 'location';
        $this->feedback('idle', null);
    }

    protected function finalizePutaway(?string $reason): void
    {
        $cageId = $this->scannedCageId;
        $locationId = $this->scannedLocationId;

        try {
            $cage = DB::transaction(function () use ($cageId, $locationId) {
                // Lock kedua row supaya aman dari race condition (dua driver
                // scan cage/lokasi yang sama nyaris bersamaan) — idempotency
                // sisi server, bukan cuma guard client di komponen scan.
                $freshCage = Cage::where('id', $cageId)->lockForUpdate()->first();

                if (! $freshCage || $freshCage->status !== CageStatus::PENDING) {
                    throw new \RuntimeException('already-processed');
                }

                $freshLocation = Location::where('id', $locationId)->lockForUpdate()->first();
                $occupied = Cage::where('location_id', $locationId)->where('status', '!=', CageStatus::OUT)->count();

                if (! $freshLocation || $freshLocation->isFull($occupied)) {
                    throw new \RuntimeException('location-full');
                }

                $freshCage->update([
                    'status' => CageStatus::STORED,
                    'location_id' => $locationId,
                    'placed_at' => now(),
                ]);

                // Revisi P3-9: nomor Code dibuat sekarang (lokasi baru
                // diketahui di sini), atomic dengan update status.
                app(CageCodeGenerator::class)->assign($freshCage);

                // Review #1 D-7: status Inbound Order induk dihitung ulang
                // otomatis begitu cage ini lewat PENDING (lihat
                // App\Models\InboundOrder::syncStatusFromCages) — di dalam
                // transaction yang sama, atomic dengan update status cage.
                $freshCage->inboundOrder?->syncStatusFromCages();

                // prd.md §2/§3.1/§7: log aktivitas "siapa scan apa, kapan"
                // — di dalam transaction yang sama, atomic dengan update
                // status cage-nya.
                ActivityLogger::record('putaway.scan', 'cages', $freshCage->id);

                return $freshCage;
            });
        } catch (\RuntimeException $e) {
            $this->feedback('error', match ($e->getMessage()) {
                'already-processed' => 'Peletakan cage ini sudah dikonfirmasi sebelumnya (kemungkinan pindai ganda) — tidak disimpan ulang.',
                'location-full' => 'Lokasi sudah penuh oleh proses lain. Pindai atau pilih lokasi lain.',
                default => 'Gagal mengonfirmasi peletakan, coba lagi.',
            });
            $this->resetFlow(keepMessage: true);

            return;
        }

        $this->recentPutaways->prepend([
            'cage' => $cage,
            'location' => $cage->location,
            'reason' => $reason,
            'at' => now(),
        ]);

        $this->feedback('success', "Peletakan cage {$cage->cage_id} di lokasi {$cage->location->kode} berhasil dikonfirmasi.");
        $this->resetFlow(keepMessage: true);
    }

    protected function feedback(string $status, ?string $message): void
    {
        $this->status = $status;
        $this->message = $message;
        $this->dispatch('scan-fed-back', status: $status);
    }

    protected function resetFlow(bool $keepMessage = false): void
    {
        $this->step = 'cage';
        $this->scannedCageId = null;
        $this->suggestedLocationId = null;
        $this->scannedLocationId = null;
        $this->reason = null;
        $this->kamarFilter = null;

        if (! $keepMessage) {
            $this->status = 'idle';
            $this->message = null;
        }
    }
}
