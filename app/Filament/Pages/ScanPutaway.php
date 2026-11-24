<?php

namespace App\Filament\Pages;

use App\CageStatus;
use App\Models\ActivityLog;
use App\Models\Cage;
use App\Models\Location;
use App\Models\Setting;
use App\Services\ActivityLogger;
use App\Services\CageLookupService;
use App\Services\FloorLaneService;
use App\Services\FloorLocationService;
use App\Services\LocationSuggestionService;
use App\Services\PdaDeviceService;
use App\Services\PdaPutawayService;
use App\Services\StockReservationService;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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
        return auth()->user()?->canWorkRoom() ?? false;
    }

    #[Locked]
    public ?string $putawayToken = null;

    public function mount(): void
    {
        if (auth()->user()?->forklift_zone === 'room') {
            app(PdaDeviceService::class)->sessionDevice();
            $this->putawayToken = session('putaway_device_token');
            if (! $this->putawayToken) {
                $this->putawayToken = (string) Str::uuid();
                session(['putaway_device_token' => $this->putawayToken]);
            }
            // Opening the optional online picker must not claim another cage.
        }
    }

    public function claimNext(): void
    {
        abort_unless(static::canAccess(), 403);
        if ($this->step !== 'cage') {
            return;
        }
        unset($this->pendingCages);
        $next = $this->pendingCages->firstWhere('selectable', true);
        if ($next) {
            $this->selectCage($next['cage']->cage_id);
        }
    }

    public function finishSuggested(string $code): void
    {
        abort_unless(static::canAccess(), 403);
        if ($this->step === 'cage') {
            $this->selectCage($code);
        }
        if ($this->scannedCage?->cage_id !== $code || $this->step !== 'confirm' || $this->scannedLocationId !== $this->suggestedLocationId) {
            $this->feedback('error', 'Periksa lokasi tujuan sebelum menyelesaikan peletakan.');

            return;
        }
        $this->savePutaway();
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
        'campur_disetujui' => 'Pencampuran customer/SKU disetujui',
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
        $operator = auth()->user();
        $device = $operator?->forklift_zone === 'room' ? app(PdaDeviceService::class)->sessionDevice() : null;

        return Cage::where(fn ($q) => $q->where('status', CageStatus::PENDING)->orWhereNotNull('return_pending_at'))
            ->with(['product', 'customer', 'plannedLocation', 'putawayUser'])
            ->orderByRaw('COALESCE(return_pending_at, created_at)')->orderBy('id')
            ->get()
            ->map(function (Cage $cage) use ($operator, $device) {
                $suggestion = app(LocationSuggestionService::class)->forPutaway($cage);

                return [
                    'cage' => $cage,
                    'suggested' => $suggestion,
                    'selectable' => ! $cage->putaway_claim_token || ($device !== null
                        && $cage->putaway_device_id === $device && (int) $cage->putaway_user_id === $operator->id),
                ];
            });
    }

    #[Computed]
    public function transitWarningMinutes(): int
    {
        return Setting::transitWarningMinutes();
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

        return $locations->filter(fn (Location $l) => ! $this->scannedCage || $l->allowsCustomer((int) $this->scannedCage->customer_id))->sortBy(fn (Location $l) => $l->id === $this->suggestedLocationId ? 0 : 1)->values();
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
        if ($this->scannedCageId && $this->scannedCage?->cage_id !== trim($value)) {
            $this->feedback('error', 'Selesaikan atau batalkan peletakan aktif terlebih dahulu.');

            return;
        }
        $this->resetFlow();
        $this->scan($value);
    }

    public function restartPutaway(): void
    {
        abort_unless(static::canAccess(), 403);
        if ($this->scannedCageId && $this->putawayToken) {
            Cage::whereKey($this->scannedCageId)->where('putaway_user_id', auth()->id())->where('putaway_claim_token', $this->putawayToken)
                ->where('putaway_device_id', app(PdaDeviceService::class)->sessionDevice())
                ->update(['putaway_user_id' => null, 'putaway_claim_token' => null, 'putaway_claimed_at' => null, 'putaway_device_id' => null, 'putaway_snapshot_hash' => null]);
        }
        $this->resetFlow();
        unset($this->pendingCages);
    }

    public function scan(string $value, ?string $expectedStep = null): void
    {
        abort_unless(static::canAccess(), 403);
        if ($expectedStep !== null && $expectedStep !== $this->step) {
            return;
        }

        $value = trim($value);

        if ($value === '') {
            $this->feedback('error', $this->step === 'cage'
                ? 'Pindai atau ketik kode cage terlebih dahulu.'
                : 'Pindai atau ketik kode lokasi terlebih dahulu.');

            return;
        }

        try {
            match ($this->step) {
                'cage' => $this->handleCageScan($value),
                'location' => $this->handleLocationScan($value),
                default => $this->feedback('error', 'Periksa ringkasan lalu konfirmasi peletakan, atau pilih Ubah Lokasi.'),
            };
        } catch (ValidationException $exception) {
            // Livewire returns validation failures with HTTP 200. The scanner must
            // receive feedback as well, since it does not render a form error bag.
            $this->feedback('error', collect($exception->errors())->flatten()->first());
        }
    }

    protected function handleCageScan(string $value): void
    {
        if ($message = app(CageLookupService::class)->closedReceiptMessage($value)) {
            $this->feedback('error', $message);

            return;
        }
        // Revisi P0 Item 1 (2026-09-22): resolve lewat CageAsset (identitas
        // permanen), bukan langsung ke Cage lagi — lihat CageLookupService.
        $cage = app(CageLookupService::class)->resolveActiveCage($value);

        if (! $cage) {
            $this->feedback('error', 'Barcode cage tidak ditemukan.');

            return;
        }

        if ($cage->status !== CageStatus::PENDING && ! ($cage->status === CageStatus::PARTIAL && $cage->return_pending_at)) {
            $this->feedback('error', app(FloorLocationService::class)->placementCompletedMessage($cage));

            return;
        }

        if (auth()->user()->forklift_zone === 'room') {
            $device = app(PdaDeviceService::class)->sessionDevice();
            $this->putawayToken ??= session('putaway_device_token') ?: (string) Str::uuid();
            session(['putaway_device_token' => $this->putawayToken]);
            $conflict = app(StockReservationService::class)->run($cage->customer_id, function () use ($cage, $device) {
                $candidate = $cage->fresh();
                if (! $candidate) {
                    return 'Barcode cage tidak ditemukan.';
                }
                $suggestions = app(LocationSuggestionService::class);
                $refreshPlan = ! $candidate->putaway_claim_token && ($candidate->planned_location_id || $candidate->return_pending_at);
                $destinationId = $refreshPlan ? $suggestions->forPutaway($candidate)?->id : null;
                if ($refreshPlan) {
                    app(FloorLaneService::class)->lockLocations([$candidate->planned_location_id, $destinationId]);
                }
                $locked = Cage::lockForUpdate()->findOrFail($cage->id);
                if ($locked->status !== CageStatus::PENDING && ! ($locked->status === CageStatus::PARTIAL && $locked->return_pending_at)) {
                    return app(FloorLocationService::class)->placementCompletedMessage($locked);
                }
                if ($locked->putaway_claim_token && ($locked->putaway_device_id !== $device || (int) $locked->putaway_user_id !== auth()->id())) {
                    return app(FloorLocationService::class)->placementInProgressMessage($locked);
                }
                if ($locked->putaway_claim_token) {
                    $this->putawayToken = $locked->putaway_claim_token;
                } else {
                    $previousLocation = $locked->planned_location_code;
                    if ($locked->planned_location_id || $locked->return_pending_at) {
                        $destination = $suggestions->forPutaway($locked);
                        if (! $refreshPlan || $destination?->id !== $destinationId) {
                            throw ValidationException::withMessages(['location_id' => 'Saran lokasi berubah. Pilih cage lagi untuk melihat tujuan terbaru.']);
                        }
                        if ($destination && ! app(FloorLaneService::class)->acceptsLaneContents($destination, $locked)) {
                            return 'Isi lajur tujuan berubah. Pindai ulang cage untuk mendapat tujuan yang sesuai.';
                        }
                        if ($locked->planned_location_id !== $destinationId) {
                            $locked->fill(['planned_location_id' => $destinationId, 'planned_location_code' => $destination?->kode]);
                        }
                    }
                    $locked->fill(['putaway_user_id' => auth()->id(), 'putaway_claim_token' => $this->putawayToken,
                        'putaway_claimed_at' => now(), 'putaway_device_id' => $device]);
                    $locked->putaway_snapshot_hash = app(PdaPutawayService::class)->fingerprint($locked);
                    $locked->save();
                    if ($locked->wasChanged('planned_location_id')) {
                        ActivityLogger::record('putaway.pda_claim', 'cages', $locked->id, ['location_code' => $locked->planned_location_code,
                            'previous_location_code' => $previousLocation, 'returning' => (bool) $locked->return_pending_at]);
                    }
                }

                return null;
            });
            if ($conflict !== null) {
                $this->feedback('error', $conflict);

                return;
            }
        }
        $cage->refresh();
        $suggestion = app(LocationSuggestionService::class)->forPutaway($cage);

        $this->scannedCageId = $cage->id;
        $this->suggestedLocationId = $suggestion?->id;
        $this->kamarFilter = $suggestion?->chamber ?? ($this->availableChambers[0] ?? null);
        unset($this->availableLocations);
        $this->step = 'location';

        if ($cage->planned_location_id && $suggestion && $suggestion->id === $cage->planned_location_id && $suggestion->canReceive($cage->id)) {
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

        if ($this->scannedCage && ! $location->allowsCustomer((int) $this->scannedCage->customer_id)) {
            $this->feedback('error', 'Lokasi ini khusus customer lain. Pilih petak lain.');

            return;
        }
        if ($this->scannedCage && $location->usesBlockLayout()) {
            try {
                app(FloorLaneService::class)->assertDestination($location, $this->scannedCage, 'scannedLocationId');
            } catch (ValidationException $error) {
                $this->feedback('error', $error->errors()['scannedLocationId'][0]);

                return;
            }
        }
        $this->scannedLocationId = $location->id;

        $this->reason = null;
        $this->kamarFilter = $location->chamber;
        $this->step = 'confirm';
        $this->feedback('idle', 'Periksa cage dan lokasi tujuan, lalu tekan Simpan.');
    }

    #[Computed]
    public function storageWarning(): ?string
    {
        return $this->scannedLocation && $this->scannedCage ? $this->scannedLocation->mixingWarning($this->scannedCage) : null;
    }

    #[Computed]
    public function requiresLocationReason(): bool
    {
        $expected = $this->scannedCage?->planned_location_id ?? $this->suggestedLocationId;

        return $this->scannedLocationId !== $expected || $this->storageWarning !== null;
    }

    public function savePutaway(): void
    {
        abort_unless(static::canAccess(), 403);
        if ($this->step !== 'confirm' || ! $this->scannedCageId || ! $this->scannedLocationId) {
            return;
        }

        $different = $this->requiresLocationReason;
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
            $cage = app(FloorLocationService::class)->place($cageId, $locationId, auth()->user(), $reason, $this->putawayToken);
        } catch (ValidationException $e) {
            $this->feedback('error', collect($e->errors())->flatten()->first());

            return;
        } catch (\RuntimeException $e) {
            $error = $e->getMessage();
            $current = in_array($error, ['putaway-claimed', 'already-processed'], true) ? Cage::find($cageId) : null;
            $placement = app(FloorLocationService::class);
            $this->feedback('error', match ($error) {
                'putaway-claimed' => $current ? $placement->placementInProgressMessage($current) : 'Tugas sudah tidak tersedia. Perbarui antrean.',
                'already-processed' => $current ? $placement->placementCompletedMessage($current) : 'Tugas sudah tidak tersedia. Perbarui antrean.',
                'location-full' => 'Lokasi sudah penuh oleh proses lain. Pindai atau pilih lokasi lain.',
                default => 'Gagal mengonfirmasi peletakan, coba lagi.',
            });
            $this->resetFlow(keepMessage: true);

            return;
        }

        unset($this->recentPutaways, $this->pendingCages);

        $this->feedback('success', "Peletakan cage {$cage->cage_id} di lokasi {$cage->location->kode} berhasil dikonfirmasi.");
        $this->resetFlow(keepMessage: true);
        if (auth()->user()->forklift_zone === 'room') {
            $this->claimNext();
        }
    }

    protected function feedback(string $status, ?string $message): void
    {
        $this->status = $status;
        $this->message = $message;
        $this->dispatch('scan-fed-back', status: $status, message: $message);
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
