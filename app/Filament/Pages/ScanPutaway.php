<?php

namespace App\Filament\Pages;

use App\CageStatus;
use App\Models\ActivityLog;
use App\Models\Cage;
use App\Models\Location;
use App\Services\CageLookupService;
use App\Services\FloorLocationService;
use App\Services\LocationSuggestionService;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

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
        return 'Pindai cage, periksa lokasi pada label, lalu konfirmasi peletakan.';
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

    /** cage | location | confirm */
    #[Locked]
    public string $step = 'cage';

    #[Locked]
    public ?int $scannedCageId = null;

    #[Locked]
    public ?int $suggestedLocationId = null;

    #[Locked]
    public ?int $scannedLocationId = null;

    public ?string $reason = null;

    /** Revisi B2: filter satu kamar untuk daftar pilihan lokasi. */
    public ?string $kamarFilter = null;

    /** idle | success | error — prop untuk <x-barcode-scan-input> */
    public string $status = 'idle';

    public ?string $message = null;

    #[Computed]
    public function recentPutaways(): Collection
    {
        $logs = ActivityLog::query()
            ->where('user_id', auth()->id())
            ->where('aksi', 'putaway.scan')->where('tabel', 'cages')
            ->whereBetween('waktu', [today()->subDays(2), now()])
            ->orderByDesc('waktu')->orderByDesc('id')->get();
        $cages = Cage::whereIn('id', $logs->pluck('record_id'))->get()->keyBy('id');

        return $logs->map(fn (ActivityLog $log) => [
            'cage' => $cages->get($log->record_id),
            'cage_code' => $log->metadata['cage_code'] ?? $cages->get($log->record_id)?->cage_id ?? 'Cage #'.$log->record_id,
            'location_code' => $log->metadata['location_code'] ?? null,
            'reason' => $log->metadata['reason'] ?? null,
            'at' => $log->waktu,
        ]);
    }

    #[Computed]
    public function pendingCages(): Collection
    {
        return Cage::where('status', CageStatus::PENDING)
            ->with(['product', 'customer', 'plannedLocation'])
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
        if (blank($this->kamarFilter)) {
            return collect();
        }

        $locations = app(LocationSuggestionService::class)->availableLocations($this->kamarFilter, $this->scannedCageId);

        return $locations->sortBy(fn (Location $l) => $l->id === $this->suggestedLocationId ? 0 : 1)->values();
    }

    #[Computed]
    public function availableChambers(): array
    {
        return app(LocationSuggestionService::class)->availableChambers($this->scannedCageId);
    }

    public function setKamarFilter(?string $kamar): void
    {
        $this->kamarFilter = filled($kamar) ? $kamar : null;
        unset($this->availableLocations);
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
    public function selectCage(string $value): void
    {
        abort_unless(static::canAccess(), 403);
        $this->resetFlow();
        $this->handleCageScan(trim($value));
    }

    public function restartPutaway(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->resetFlow();
    }

    public function scan(string $value): void
    {
        abort_unless(static::canAccess(), 403);
        $value = trim($value);

        if ($value === '') {
            return;
        }

        match ($this->step) {
            'cage' => $this->handleCageScan($value),
            'location' => $this->handleLocationScan($value),
            default => null, // Konfirmasi tidak menerima scan tambahan.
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
        $this->kamarFilter = $suggestion?->chamber ?? ($this->availableChambers[0] ?? null);
        unset($this->availableLocations);
        $this->step = 'location';

        if ($cage->planned_location_id && $suggestion && $suggestion->canReceive($cage->id)) {
            $this->scannedLocationId = $suggestion->id;
            $this->step = 'confirm';
            $this->feedback('success', 'Lokasi pada label: '.$suggestion->kode.'. Jika sesuai, tekan OK.');

            return;
        }

        $suggestionText = $suggestion ? "Lokasi disarankan: {$suggestion->kode}." : 'Tidak ada lokasi kosong tersedia — hubungi admin.';
        $this->feedback('success', "Cage {$cage->cage_id} ({$cage->product->kode}) ditemukan. {$suggestionText} Pindai atau pilih lokasi.");
    }

    protected function handleLocationScan(string $value): void
    {
        $location = Location::findByBarcode($value);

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

        $occupied = $location->occupyingCages()->count();

        if (! $location->canReceive($this->scannedCageId)) {
            $this->feedback('error', "Lokasi {$location->kode} sudah penuh atau slotnya dipesan untuk peletakan lain.");

            return;
        }

        $this->scannedLocationId = $location->id;

        $this->reason = null;
        $this->kamarFilter = $location->chamber;
        $this->step = 'confirm';
        $this->feedback('idle', 'Periksa cage dan lokasi tujuan, lalu tekan Simpan.');
    }

    public function savePutaway(): void
    {
        abort_unless(static::canAccess(), 403);
        if ($this->step !== 'confirm' || ! $this->scannedCageId || ! $this->scannedLocationId) {
            return;
        }

        $different = $this->scannedLocationId !== $this->suggestedLocationId;
        if ($different && ! array_key_exists((string) $this->reason, self::REASON_LABELS)) {
            $this->feedback('error', 'Alasan perubahan lokasi wajib dipilih sebelum menyimpan.');

            return;
        }

        $this->finalizePutaway($different ? $this->reason : null);
    }

    public function cancelReason(): void
    {
        // Batal pilih lokasi ini, kembali scan lokasi lain — cage yang
        // sudah discan tetap dipertahankan supaya driver tidak perlu
        // scan ulang cage-nya.
        $this->scannedLocationId = null;
        unset($this->scannedLocation);
        $this->reason = null;
        $this->step = 'location';
        $this->feedback('idle', null);
    }

    protected function finalizePutaway(?string $reason): void
    {
        $cageId = $this->scannedCageId;
        $locationId = $this->scannedLocationId;

        try {
            $cage = app(FloorLocationService::class)->place($cageId, $locationId, auth()->user(), $reason);
        } catch (\RuntimeException $e) {
            $this->feedback('error', match ($e->getMessage()) {
                'already-processed' => 'Peletakan cage ini sudah dikonfirmasi sebelumnya (kemungkinan pindai ganda) — tidak disimpan ulang.',
                'location-full' => 'Lokasi sudah penuh oleh proses lain. Pindai atau pilih lokasi lain.',
                default => 'Gagal mengonfirmasi peletakan, coba lagi.',
            });
            $this->resetFlow(keepMessage: true);

            return;
        }

        unset($this->recentPutaways, $this->pendingCages);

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
        unset($this->scannedCage, $this->suggestedLocation, $this->scannedLocation, $this->availableLocations, $this->availableChambers);

        if (! $keepMessage) {
            $this->status = 'idle';
            $this->message = null;
        }
    }
}
