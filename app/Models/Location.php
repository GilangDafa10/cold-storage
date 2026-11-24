<?php

namespace App\Models;

use App\CageStatus;
use App\Services\ActivityLogger;
use App\Services\FloorLaneService;
use App\Services\StorageZoneService;
use App\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Location extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (self $location): void {
            $geometry = ['block', 'position_number', 'lane', 'depth', 'rack_code', 'rack_column', 'rack_level'];
            if ($location->exists && ($location->isDirty($geometry) || ((filled($location->getRawOriginal('block')) || filled($location->getRawOriginal('rack_code'))) && $location->isDirty(['chamber', 'kode', 'baris', 'kolom', 'location_type'])))) {
                throw ValidationException::withMessages(['block' => 'Koordinat lokasi yang sudah tersimpan tidak dapat diubah. Buat lokasi baru sesuai posisi fisik.']);
            }
            if (filled($location->rack_code)) {
                if (filled($location->block) || filled($location->lane) || filled($location->depth) || filled($location->position_number)) {
                    throw ValidationException::withMessages(['rack_code' => 'Posisi rak tidak memakai blok, lajur, atau kedalaman lantai.']);
                }
                $location->forceFill(static::normalizeRackData($location->getAttributes()));
                if (! $location->exists && static::where(fn ($q) => $q->where('kode', $location->kode)->orWhere('legacy_kode', $location->kode))->exists()) {
                    throw ValidationException::withMessages(['rack_code' => 'Posisi '.$location->kode.' sudah terdaftar.']);
                }
                if ($location->exists && $location->isDirty('max_weight_kg') && $location->max_weight_kg !== null) {
                    $tooHeavy = fn ($q) => $q->whereRaw('COALESCE(net_kg, 0) + COALESCE(tare_kg, 0) > CAST(? AS NUMERIC)', [(float) $location->max_weight_kg]);
                    if ($location->occupyingCages()->where($tooHeavy)->exists() || $location->pendingInboundCages()->where($tooHeavy)->exists()) {
                        throw ValidationException::withMessages(['max_weight_kg' => 'Batas beban lebih kecil dari berat total cage yang menempati atau dipesan untuk posisi ini.']);
                    }
                }
            } elseif (filled($location->rack_column) || filled($location->rack_level) || filled($location->max_weight_kg)) {
                throw ValidationException::withMessages(['rack_code' => 'Isi kode rak untuk menggunakan konfigurasi posisi rak.']);
            }
            if (filled($location->block)) {
                $location->forceFill(static::normalizeBlockData($location->getAttributes()));
                if (! $location->exists && static::where(fn ($query) => $query->where('kode', $location->kode)->orWhere('legacy_kode', $location->kode))->exists()) {
                    throw ValidationException::withMessages(['block' => 'Lokasi '.$location->kode.' sudah terdaftar.']);
                }
            } elseif (filled($location->lane) || filled($location->depth) || filled($location->position_number)) {
                throw ValidationException::withMessages(['block' => 'Isi blok untuk menggunakan nomor, lajur, dan kedalaman.']);
            }

            $settings = ['location_type', 'storage_zone', 'assigned_customer_id', 'max_weight_kg'];
            if ($location->isDirty($settings)) {
                $custom = $location->exists || ($location->location_type && $location->location_type !== 'floor') || filled($location->storage_zone) || $location->assigned_customer_id;
                if ($custom && auth()->user()) {
                    abort_unless(auth()->user()->is_active && auth()->user()->role === UserRole::SUPERVISOR, 403);
                }
                validator($location->getAttributes(), [
                    'location_type' => 'sometimes|required|in:floor,rack',
                    'storage_zone' => 'nullable|string|max:50',
                    'assigned_customer_id' => 'nullable|integer|exists:customers,id',
                ])->validate();
                if ($location->assigned_customer_id && ($location->exists || $location->usesBlockLayout())) {
                    $other = fn ($q) => $q->where('customer_id', '!=', $location->assigned_customer_id);
                    if ($location->usesBlockLayout() && app(FloorLaneService::class)->peers($location)->where(fn ($peer) => $peer
                        ->whereHas('occupyingCages', $other)->orWhereHas('pendingInboundCages', $other)
                        ->orWhere(fn ($assigned) => $assigned->whereNotNull('assigned_customer_id')->where('assigned_customer_id', '!=', $location->assigned_customer_id)))->exists()) {
                        throw ValidationException::withMessages(['assigned_customer_id' => 'Lajur ini sudah berisi, dipesan, atau ditetapkan untuk customer lain.']);
                    }
                    if ($location->occupyingCages()->where($other)->exists() || $location->pendingInboundCages()->where($other)->exists()) {
                        throw ValidationException::withMessages(['assigned_customer_id' => 'Lokasi masih berisi atau dipesan customer lain. Pindahkan cage atau ubah tujuan antreannya dahulu.']);
                    }
                }
            }
            if (! $location->isDirty('kapasitas') && ! ($location->location_type === 'floor' && $location->isDirty('location_type'))) {
                return;
            }
            $occupied = $location->exists ? $location->committedStackHeight() : 0;
            validator(['kapasitas' => $location->getAttributes()['kapasitas'] ?? null], [
                'kapasitas' => ['nullable', 'integer', 'min:'.max(1, $occupied)],
            ], [
                'kapasitas.integer' => 'Kapasitas harus berupa jumlah cage bulat.',
                'kapasitas.min' => $occupied > 0
                    ? "Petak membutuhkan minimal {$occupied} tingkat untuk tumpukan dan antrean peletakannya."
                    : 'Kapasitas minimal 1 cage.',
            ])->validate();
        });
        static::updated(function (self $location): void {
            $fields = ['location_type', 'storage_zone', 'assigned_customer_id', 'max_weight_kg'];
            if ($location->wasChanged($fields)) {
                ActivityLogger::record('location.settings', 'locations', $location->id, [
                    'before' => array_intersect_key($location->getRawOriginal(), array_flip($fields)),
                    'after' => $location->only($fields),
                ]);
            }
        });
    }

    public function save(array $options = []): bool
    {
        $usesGeometry = filled($this->block) || filled($this->getRawOriginal('block'))
            || filled($this->rack_code) || filled($this->getRawOriginal('rack_code'));
        $syncFloorCapacity = ! filled($this->rack_code) && ($this->location_type ?? 'floor') === 'floor'
            && (! $this->exists || $this->isDirty(['kapasitas', 'location_type']));
        if (! $usesGeometry && ! $syncFloorCapacity) {
            return parent::save($options);
        }
        if (! $this->exists && $usesGeometry) {
            $this->forceFill(filled($this->rack_code) ? static::normalizeRackData($this->getAttributes()) : static::normalizeBlockData($this->getAttributes()));
        }

        return DB::transaction(function () use ($options, $syncFloorCapacity) {
            if ($syncFloorCapacity) {
                // Serialize new floor points and imports with changes to the warehouse-wide limit.
                $this->kapasitas = Setting::lockedMaxStackHeight();
            }
            // Same lock order as stock operations; metadata cannot race a placement in the lane.
            if ($this->isDirty('assigned_customer_id') && $this->assigned_customer_id) {
                Customer::whereKey($this->assigned_customer_id)->lockForUpdate()->firstOrFail();
            }
            if ($this->exists) {
                app(FloorLaneService::class)->lockLocations([$this->id]);
            } elseif ($this->usesBlockLayout()) {
                app(FloorLaneService::class)->peers($this)->orderBy('id')->lockForUpdate()->get();
            }

            return parent::save($options);
        }, 3);
    }

    protected $fillable = [
        'kode',
        'chamber',
        'baris',
        'level',
        'kolom',
        'legacy_kode',
        'block', 'position_number', 'lane', 'depth',
        'rack_code', 'rack_column', 'rack_level', 'max_weight_kg',
        'location_type',
        'storage_zone',
        'assigned_customer_id',
        'kapasitas',
        'status',
    ];

    /** Titik lantai Kamar–Baris–Kolom; level ditentukan oleh tumpukan cage. */
    public const KODE_PATTERN = '/^[A-Z0-9]+-\d{2}-\d{2}$/';

    public const ROOM_NUMBER_PATTERN = '/^[1-9][0-9]*$/';

    public static function composeKode(string $kamar, int|string $baris, int|string $kolom): string
    {
        return sprintf('%s-%02d-%02d', strtoupper(trim($kamar)), (int) $baris, (int) $kolom);
    }

    public function usesBlockLayout(): bool
    {
        return filled($this->block) && $this->location_type === 'floor';
    }

    public function isRackSlot(): bool
    {
        return $this->location_type === 'rack' && filled($this->rack_code);
    }

    public static function normalizeRackData(array $data): array
    {
        $data['rack_code'] = strtoupper(trim((string) ($data['rack_code'] ?? '')));
        $data['kapasitas'] ??= 1;
        $data['location_type'] ??= 'rack';
        $data['status'] ??= 'blocked';
        validator($data, [
            'chamber' => ['required', 'regex:'.self::ROOM_NUMBER_PATTERN, 'max:50'],
            'rack_code' => ['required', 'regex:/^[A-HJ-NP-Z]$/D'],
            'rack_column' => 'required|integer|min:1|max:99',
            'rack_level' => 'required|integer|min:1|max:99',
            'location_type' => 'required|in:rack',
            'kapasitas' => 'required|integer|in:1',
            'status' => 'required|in:normal,blocked',
            'max_weight_kg' => ['nullable', 'numeric', 'gt:0', 'max:99999999.99', 'decimal:0,2', 'required_if:status,normal'],
        ], [
            'kapasitas.in' => 'Satu posisi rak hanya untuk satu cage.',
            'max_weight_kg.required_if' => 'Isi batas beban dari vendor sebelum posisi rak dapat digunakan.',
            'rack_code.regex' => 'Kode rak harus satu huruf A–Z, tanpa I atau O.',
        ])->validate();
        $data['kode'] = sprintf('%s-%s%02d-%d', $data['chamber'], $data['rack_code'], $data['rack_column'], $data['rack_level']);
        // Rack levels share a column; the legacy floor-point unique key must not merge them.
        $data['baris'] = null;
        $data['kolom'] = (int) $data['rack_column'];
        $data['level'] = (string) $data['rack_level'];

        return $data;
    }

    public function assertCageWeight(Cage $cage, string $field): void
    {
        if (! $this->isRackSlot()) {
            return; // Legacy type labels are not configured rack positions.
        }
        $gross = (float) $cage->net_kg + (float) $cage->tare_kg;
        if (! $this->isRackSlot() || ! $this->max_weight_kg || $gross <= 0) {
            throw ValidationException::withMessages([$field => 'Konfigurasi rak dan batas beban vendor harus lengkap sebelum digunakan.']);
        }
        if ($gross > (float) $this->max_weight_kg + .005) {
            throw ValidationException::withMessages([$field => 'Berat total cage '.number_format($gross, 2).' kg melebihi batas posisi rak '.number_format((float) $this->max_weight_kg, 2).' kg.']);
        }
    }

    public static function normalizeBlockData(array $data): array
    {
        $data['block'] = strtoupper(trim((string) ($data['block'] ?? '')));
        validator($data, [
            'chamber' => ['required', 'regex:'.self::ROOM_NUMBER_PATTERN, 'max:50'],
            'block' => ['required', 'regex:/^[A-HJ-NP-Z]$/D'],
            'lane' => 'required|integer|min:1|max:50', 'depth' => 'required|integer|in:1,2',
            'location_type' => 'sometimes|in:floor',
        ], ['block.regex' => 'Blok harus satu huruf A–Z, tanpa I atau O.'])->validate();
        $number = ((int) $data['lane'] - 1) * 2 + (int) $data['depth'];
        if ($number > 99 || (filled($data['position_number'] ?? null) && (int) $data['position_number'] !== $number)) {
            throw ValidationException::withMessages(['position_number' => 'Nomor petak harus sesuai pasangan lajur: ganjil di depan, genap di belakang; maksimal 99.']);
        }
        $data['position_number'] = $number;
        $data['kode'] = sprintf('%s-%s%02d', $data['chamber'], $data['block'], $number);
        // Compatibility projections for existing selectors; geometry rules use lane/depth.
        $data['baris'] = $data['block'];
        $data['kolom'] = $number;
        $data['location_type'] = 'floor';

        return $data;
    }

    public function scopeAccessibleFromAisle($query, ?Cage $placing = null): void
    {
        $lanes = app(FloorLaneService::class);
        $lanes->accessibleQuery($query);
        if ($placing) {
            $lanes->offlineFrontClearQuery($query, $placing);
        }
    }

    public function scopeRearFirstFor(Builder $query, Cage $cage): void
    {
        app(FloorLaneService::class)->rearFirstQuery($query, $cage);
    }

    /** Barcode label lama tetap valid setelah kamar A/B/C dinomori 1/2/3. */
    public static function findByBarcode(string $barcode): ?self
    {
        $location = static::where(fn ($q) => $q->where('kode', $barcode)->orWhere('legacy_kode', $barcode))->first();
        if ($location) {
            return $location;
        }
        if (preg_match('/^([ABC])(-\d{2}-\d{2})$/', $barcode, $parts)) {
            $code = ['A' => '1', 'B' => '2', 'C' => '3'][$parts[1]].$parts[2];

            return static::where('kode', $code)->first();
        }

        return null;
    }

    /**
     * Urutan alami kamar -> baris -> level. Kolom-kolom ini string, jadi
     * ORDER BY biasa mengurutkan "10" sebelum "2" (dan "10K" sebelum "4K"):
     * panjang dulu, baru nilainya -- benar untuk angka tanpa nol di depan
     * dan aman untuk nilai non-angka (tidak di-CAST, tidak error di Postgres).
     */
    public function scopeNaturalOrder($query): void
    {
        $query->orderByRaw('LENGTH(chamber)')->orderBy('chamber')
            ->orderByRaw('LENGTH(baris)')->orderBy('baris')
            ->orderBy('kolom')->orderByRaw('LENGTH(level)')->orderBy('level')->orderBy('id');
    }

    /**
     * Revisi A2 (K1): kapasitas NULL = tidak dibatasi. SATU sumber kebenaran
     * -- JANGAN bandingkan `$x >= $location->kapasitas` langsung di tempat
     * lain: di PHP `3 >= null` bernilai TRUE (lokasi tanpa batas dianggap
     * penuh), di SQL `count < NULL` bernilai NULL (lokasi hilang dari
     * filter). Gagalnya diam-diam, makanya semua titik wajib lewat sini.
     */
    public function isUnlimited(): bool
    {
        return $this->kapasitas === null;
    }

    public function isFull(?int $occupied): bool
    {
        $occupied ??= $this->occupyingCages()->count();

        return $this->kapasitas !== null && $occupied >= $this->kapasitas;
    }

    /** Sisa slot; null = tidak dibatasi. */
    public function sisaKapasitas(?int $occupied): ?int
    {
        $occupied ??= $this->occupyingCages()->count();

        return $this->kapasitas === null ? null : max(0, $this->kapasitas - $occupied);
    }

    /** Persen terpakai (bilangan bulat); null = tidak dihitung (tanpa batas / kapasitas 0). */
    public function persenOkupansi(?int $occupied): ?int
    {
        $occupied ??= $this->occupyingCages()->count();

        return ($this->kapasitas === null || $this->kapasitas <= 0)
            ? null
            : (int) round(($occupied / $this->kapasitas) * 100);
    }

    /** SQL: subquery jumlah cage yang menempati (status STORED/PARTIAL), untuk scope di bawah. */
    private static function occupiedSql(): string
    {
        return "(select count(*) from cages where cages.location_id = locations.id and cages.status IN ('STORED', 'PARTIAL'))";
    }

    // A legacy stack may have missing positions. New cages go above its highest level.
    private const STACK_HEIGHT_SQL = 'CASE WHEN MAX(stack_position) > COUNT(*) THEN MAX(stack_position) ELSE COUNT(*) END';

    public function occupiedStackHeight(): int
    {
        if ($this->relationLoaded('occupyingCages')) {
            return max((int) $this->occupyingCages->max('stack_position'), $this->occupyingCages->count());
        }

        if (array_key_exists('occupying_cages_max_stack_position', $this->getAttributes()) && isset($this->occupying_cages_count)) {
            return max((int) $this->occupying_cages_max_stack_position, (int) $this->occupying_cages_count);
        }

        return (int) $this->occupyingCages()->selectRaw(self::STACK_HEIGHT_SQL.' as height')->toBase()->value('height');
    }

    /** Lokasi yang masih bisa menerima cage: tanpa batas ATAU jumlah < kapasitas. */
    public function scopeHasRoom($query, ?int $exceptCageId = null): void
    {
        $query->whereDoesntHave('pendingInboundCages', fn ($q) => $q->whereNotNull('putaway_device_id')->when($exceptCageId, fn ($q) => $q->whereKeyNot($exceptCageId)));
        $query->withSpareCapacity($exceptCageId);
    }

    public function scopeWithSpareCapacity(Builder $query, ?int $exceptCageId = null, ?int $leavingCageId = null): void
    {
        $pending = "(select count(*) from cages where cages.planned_location_id = locations.id and (cages.status = 'PENDING' or cages.return_pending_at is not null or cages.in_transit_at is not null)".($exceptCageId ? ' and cages.id <> ?' : '').')';
        $height = '(select '.self::STACK_HEIGHT_SQL." from cages where cages.location_id = locations.id and cages.status IN ('STORED', 'PARTIAL')"
            .($leavingCageId ? ' and cages.id <> ?' : '').')';
        $bindings = array_values(array_filter([$leavingCageId, $exceptCageId]));
        $query->where(function ($q) use ($height, $pending, $bindings) {
            $q->whereNull('locations.kapasitas')
                ->orWhereRaw($height.' + '.$pending.' < locations.kapasitas', $bindings);
        });
    }

    /** Kebalikan hasRoom: berkapasitas angka DAN sudah penuh (tanpa batas tidak pernah penuh). */
    public function scopeIsFull($query): void
    {
        $query->whereNotNull('locations.kapasitas')
            ->whereRaw(self::occupiedSql().' >= locations.kapasitas');
    }

    public function assignedCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'assigned_customer_id');
    }

    public function scopeForCustomer($query, int $customerId): void
    {
        $query->where(fn ($q) => $q->whereNull('assigned_customer_id')->orWhere('assigned_customer_id', $customerId));
    }

    public function scopeCompatibleWith($query, Cage $cage): void
    {
        app(StorageZoneService::class)->compatibleQuery($query, $cage);
        $different = fn ($q) => $q->whereKeyNot($cage->id ?? 0)->where(fn ($q) => $q->where('customer_id', '!=', $cage->customer_id)->orWhere('product_id', '!=', $cage->product_id));
        $query->forCustomer((int) $cage->customer_id)->whereDoesntHave('occupyingCages', $different)->whereDoesntHave('pendingInboundCages', $different);
        app(FloorLaneService::class)->compatibleQuery($query, $cage);
        $gross = (float) $cage->net_kg + (float) $cage->tare_kg;
        $query->where(fn ($q) => $q->whereNull('locations.rack_code')
            ->orWhere(fn ($rack) => $rack->whereNotNull('locations.rack_code')->whereNotNull('locations.max_weight_kg')
                ->where('locations.max_weight_kg', '>=', max(.01, $gross))->whereRaw('CAST(? AS DECIMAL(11, 2)) > 0', [$gross])));
    }

    public function allowsCustomer(int $customerId): bool
    {
        return ! $this->assigned_customer_id || (int) $this->assigned_customer_id === $customerId;
    }

    public function mixingWarning(Cage $cage): ?string
    {
        $different = fn ($q) => $q->whereKeyNot($cage->id ?? 0)->where(fn ($q) => $q->where('customer_id', '!=', $cage->customer_id)->orWhere('product_id', '!=', $cage->product_id));

        return $this->occupyingCages()->where($different)->exists() || $this->pendingInboundCages()->where($different)->exists()
            ? 'Petak berisi atau dipesan customer/SKU lain. Pilih petak lain atau isi alasan pencampuran.' : null;
    }

    public function cages(): HasMany
    {
        return $this->hasMany(Cage::class);
    }

    /**
     * Cage yang benar-benar "menempati" lokasi ini terhadap kapasitas —
     * definisi kanonik yang sama dipakai `ScanPutaway`/`LocationSuggestionService`
     * (status STORED/PARTIAL; PENDING tidak mungkin match karena
     * location_id-nya masih null sebelum putaway). Dipakai laporan Okupansi
     * supaya angkanya taut, bukan hitungan terpisah yang bisa mencong.
     */
    public function occupyingCages(): HasMany
    {
        return $this->cages()->whereIn('status', [CageStatus::STORED, CageStatus::PARTIAL]);
    }

    public function pendingInboundCages(): HasMany
    {
        return $this->hasMany(Cage::class, 'planned_location_id')->where(fn ($q) => $q->where('status', CageStatus::PENDING)->orWhereNotNull('return_pending_at')->orWhereNotNull('in_transit_at'));
    }

    public function committedCageCount(?int $exceptCageId = null): int
    {
        return $this->occupyingCages()->count() + $this->pendingInboundCages()
            ->when($exceptCageId, fn ($q) => $q->whereKeyNot($exceptCageId))->count();
    }

    public function committedStackHeight(?int $exceptCageId = null): int
    {
        if ($exceptCageId === null && isset($this->pending_inbound_cages_count)) {
            return $this->occupiedStackHeight() + (int) $this->pending_inbound_cages_count;
        }

        return $this->occupiedStackHeight() + $this->pendingInboundCages()
            ->when($exceptCageId, fn ($q) => $q->whereKeyNot($exceptCageId))->count();
    }

    /** A prepared offline placement owns this physical stack until acknowledged or cancelled. */
    public function hasOfflinePutaway(?int $exceptCageId = null): bool
    {
        return $this->pendingInboundCages()->whereNotNull('putaway_device_id')
            ->when($exceptCageId, fn ($q) => $q->whereKeyNot($exceptCageId))->exists();
    }

    /** Receiving policy does not change existing occupancy or outbound access. */
    public function scopeForReceiving(Builder $query): Builder
    {
        return $query->when(! config('app.rack_storage_enabled', false), fn ($q) => $q->where('location_type', 'floor'));
    }

    public function acceptsStorage(?int $cageId = null): bool
    {
        if ($this->location_type !== 'rack' || config('app.rack_storage_enabled', false)) {
            return true;
        }

        // An already-prepared PDA may have placed this cage while offline.
        return $cageId !== null && $this->pendingInboundCages()->whereKey($cageId)
            ->whereNotNull('putaway_claim_token')->whereNotNull('putaway_device_id')->exists();
    }

    public function canReceive(?int $exceptCageId = null): bool
    {
        return $this->acceptsStorage($exceptCageId) && ! $this->hasOfflinePutaway($exceptCageId) && $this->status !== 'blocked' && (! $this->isRackSlot() || (float) $this->max_weight_kg > 0) && ! $this->isFull($this->committedStackHeight($exceptCageId))
            && (! $this->usesBlockLayout() || static::whereKey($this->id)->accessibleFromAisle()->exists());
    }

    /**
     * Ringkasan okupansi keseluruhan — satu sumber kebenaran dipakai
     * bersama oleh `LaporanOkupansi` (tabel per lokasi) dan
     * `OperationalOverviewWidget` (Dashboard, prd.md §5.5 baris
     * "Dashboard": okupansi (%)), supaya angka di kedua tempat itu tidak
     * pernah beda sendiri-sendiri. Cuma lokasi normal (bukan blocked) yang
     * dihitung — lokasi blocked bukan storage yang benar-benar bisa
     * dipakai, sama seperti `LocationSuggestionService` yang mengecualikan
     * lokasi blocked dari saran.
     *
     * @return array{total: int, kosong: int, sebagian: int, penuh: int, persen: float}
     */
    public static function occupancySummary(): array
    {
        // Same physical occupancy as occupyingCages(): only STORED and PARTIAL.
        // Group before joining so each location contributes its capacity exactly once.
        $occupied = Cage::query()->select('location_id')->selectRaw('COUNT(*) as occupied')
            ->whereIn('status', [CageStatus::STORED, CageStatus::PARTIAL])->groupBy('location_id');
        $locations = static::query()->where('locations.status', '!=', 'blocked')
            ->leftJoinSub($occupied, 'occupancy', 'occupancy.location_id', '=', 'locations.id')
            ->select('locations.kapasitas')->selectRaw('COALESCE(occupancy.occupied, 0) as occupied');
        $summary = DB::query()->fromSub($locations, 'location_totals')->selectRaw('
            COUNT(*) as total,
            COALESCE(SUM(CASE WHEN kapasitas IS NULL THEN 1 ELSE 0 END), 0) as unlimited,
            COALESCE(SUM(CASE WHEN occupied = 0 THEN 1 ELSE 0 END), 0) as kosong,
            COALESCE(SUM(CASE WHEN kapasitas IS NOT NULL AND occupied >= kapasitas THEN 1 ELSE 0 END), 0) as penuh,
            COALESCE(SUM(CASE WHEN occupied > 0 AND (kapasitas IS NULL OR occupied < kapasitas) THEN 1 ELSE 0 END), 0) as sebagian,
            COALESCE(SUM(kapasitas), 0) as capacity,
            COALESCE(SUM(CASE WHEN kapasitas IS NOT NULL THEN occupied ELSE 0 END), 0) as used
        ')->first();

        // Unlimited locations remain excluded from both sides of the percentage.
        return [
            'total' => (int) $summary->total,
            'kosong' => (int) $summary->kosong,
            'penuh' => (int) $summary->penuh,
            'sebagian' => (int) $summary->sebagian,
            'persen' => $summary->capacity > 0 ? round(($summary->used / $summary->capacity) * 100, 1) : 0.0,
            'unlimited' => (int) $summary->unlimited,
            'capacity' => (int) $summary->capacity,
        ];
    }

    protected function casts(): array
    {
        return [
            'kapasitas' => 'integer',
            'kolom' => 'integer',
            'position_number' => 'integer', 'lane' => 'integer', 'depth' => 'integer',
            'rack_column' => 'integer', 'rack_level' => 'integer', 'max_weight_kg' => 'decimal:2',
        ];
    }

    /**
     * Review #1 D-6 (2026-08-31): Master Lokasi dulu cuma tampilkan status
     * mentah "aktif"/"nonaktif" untuk SEMUA baris, tidak membedakan lokasi
     * yang kosong dari yang sedang penuh — prd.md §4.4 minta tiga state:
     * kosong / terisi / blocked. Dua yang pertama BUKAN field manual,
     * mereka dihitung dari okupansi cage sungguhan supaya tidak pernah bisa
     * mencong dari data asli (dibanding kalau disimpan manual dan lupa
     * di-update). `blocked` (dari kolom `status`) tetap satu-satunya bit
     * manual — dipakai untuk lokasi rusak/maintenance yang sengaja
     * dikecualikan dari saran putaway, terlepas dari terisi atau tidak.
     *
     * Pakai `occupying_cages_count` kalau sudah di-eager-load (withCount),
     * fallback query relasi langsung kalau belum — supaya method ini aman
     * dipanggil di konteks mana pun tanpa mewajibkan caller eager-load dulu.
     */
    public function occupancyStatus(): string
    {
        if ($this->status === 'blocked') {
            return 'blocked';
        }

        $occupied = $this->occupying_cages_count ?? $this->occupyingCages()->count();

        return $occupied > 0 ? 'terisi' : 'kosong';
    }

    public static function occupancyStatusLabel(string $status): string
    {
        return match ($status) {
            'kosong' => 'Kosong',
            'terisi' => 'Terisi',
            'blocked' => 'Tidak Dapat Digunakan',
            default => $status,
        };
    }
}
