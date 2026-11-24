<?php

namespace App\Models;

use App\Services\StorageZoneService;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Pengaturan aplikasi — single-row (selalu id=1), lihat migration
 * `create_settings_table` untuk konteks lengkap (Review #1 T-5).
 */
class Setting extends Model
{
    public const DEFAULT_MAX_STACK_HEIGHT = 8;

    public function save(array $options = []): bool
    {
        if (! $this->isDirty('max_stack_height')) {
            return parent::save($options);
        }

        $this->id ??= 1;
        if ((int) $this->getKey() !== 1) {
            throw ValidationException::withMessages(['max_stack_height' => 'Batas tumpukan hanya dapat diubah pada pengaturan utama.']);
        }

        return $this->getConnection()->transaction(function () use ($options): bool {
            $current = static::query()->whereKey(1)->lockForUpdate()->first();
            if ($this->exists && $current?->max_stack_height !== $this->getOriginal('max_stack_height')) {
                throw ValidationException::withMessages(['max_stack_height' => 'Tinggi tumpukan sudah berubah. Muat ulang pengaturan sebelum menyimpan.']);
            }

            return parent::save($options);
        }, 3);
    }

    protected static function booted(): void
    {
        static::saving(function (self $setting): void {
            validator($setting->getAttributes(), [
                'auto_fill_tare' => 'sometimes|boolean',
                'partial_weight_tolerance_percent' => 'sometimes|numeric|between:0,100',
                'sku_completion_hours' => 'sometimes|integer|min:1|max:8760',
                'max_buried_days' => 'sometimes|required|integer|min:1|max:32767',
                'max_stack_height' => 'sometimes|required|integer|min:1|max:2147483647',
                'default_payment_terms_days' => 'sometimes|integer|min:0|max:3650',
                'pph23_rate' => 'sometimes|numeric|between:0,100',
                'coretax_code' => ['sometimes', 'regex:/^[0-9]{2}$/D'],
            ])->validate();
            if ($setting->isDirty(['speed_history_days', 'speed_fast_monthly', 'speed_slow_monthly', 'speed_fast_days', 'speed_slow_days'])) {
                validator($setting->getAttributes(), [
                    'speed_history_days' => 'required|integer|min:1|max:3650',
                    'speed_fast_monthly' => 'required|numeric|min:0.01|max:100000',
                    'speed_slow_monthly' => 'required|numeric|min:0|lt:speed_fast_monthly',
                    'speed_fast_days' => 'required|integer|min:1|max:3650',
                    'speed_slow_days' => 'required|integer|gte:speed_fast_days|max:3650',
                ])->validate();
            }
            if ($setting->isDirty('room_storage_rules')) {
                $service = app(StorageZoneService::class);
                $rules = $service->normalizeRules($setting->room_storage_rules ?? []);
                $service->assertExistingStockFits($rules);
                $setting->room_storage_rules = $rules;
            }
            if ($setting->isDirty('large_lot_min_cages')) {
                validator($setting->getAttributes(), ['large_lot_min_cages' => 'nullable|integer|min:1|max:100000'])->validate();
            }
            if ($setting->isDirty('max_stack_height')) {
                static::syncFloorCapacity($setting->max_stack_height);
            }
        });
        $invalidate = function (self $setting): void {
            static::forgetPrintCache();

            if ($setting->getConnection()->transactionLevel() > 0) {
                $setting->getConnection()->afterCommit(fn () => static::forgetPrintCache());
            }
        };

        static::saved($invalidate);
        static::deleted($invalidate);
    }

    private static function printCacheStore(): Repository
    {
        if (app()->runningUnitTests()) {
            return Cache::store('array');
        }

        return Cache::build(config('cache.stores.print-settings', [
            'driver' => 'file',
            'path' => storage_path('framework/cache/print-settings'),
            'permission' => 02770,
        ]));
    }

    private static function printCacheKey(): string
    {
        return 'print-settings.v1.'.hash('sha256', serialize([
            config('app.env'), config('database.default'),
            config('database.connections.'.config('database.default')),
        ]));
    }

    public static function forgetPrintCache(): void
    {
        static::printCacheStore()->forget(static::printCacheKey());
    }

    public static function forPrintConfig(): ?self
    {
        // Cache the wrapper too, so an empty settings table does not cause repeated queries.
        $cached = static::printCacheStore()->remember(static::printCacheKey(), 300, function () {
            return ['setting' => Schema::hasTable('settings') ? static::query()->find(1) : null];
        });

        return $cached['setting'];
    }

    protected $fillable = [
        'partial_weight_tolerance_percent', 'sku_completion_hours', 'default_payment_terms_days', 'pph23_rate', 'coretax_code',
        'company_name',
        'gateout_warning_minutes',
        'transit_warning_minutes',
        'inbound_weight_tolerance_percent', 'auto_fill_tare',
        'validate_container_numbers',
        'fifo_tolerance_days',
        'max_buried_days',
        'speed_history_days', 'speed_fast_monthly', 'speed_slow_monthly', 'speed_fast_days', 'speed_slow_days',
        'floor_rack_threshold',
        'max_stack_height',
        'large_lot_min_cages',
        'room_storage_rules',
        'company_address',
        'company_npwp',
        'company_phone',
        'company_logo_path',
        'margin_top_mm',
        'margin_right_mm',
        'margin_bottom_mm',
        'margin_left_mm',
        'doc_prefix_inbound_order',
        'doc_prefix_outbound_order',
        'doc_prefix_invoice',
        'ppn_rate',
        'dpp_numerator',
        'dpp_denominator',
        'copies_inbound_label',
        'copies_invoice',
        'copies_tanda_terima',
        'copies_surat_jalan',
        'lembar_labels_invoice',
        'lembar_labels_tanda_terima',
        'lembar_labels_surat_jalan',
        'code_format',
        'code_date_format',
    ];

    protected function casts(): array
    {
        return [
            'margin_top_mm' => 'integer',
            'gateout_warning_minutes' => 'integer',
            'transit_warning_minutes' => 'integer',
            'auto_fill_tare' => 'boolean',
            'inbound_weight_tolerance_percent' => 'decimal:2',
            'partial_weight_tolerance_percent' => 'decimal:2',
            'sku_completion_hours' => 'integer',
            'default_payment_terms_days' => 'integer',
            'pph23_rate' => 'decimal:2',
            'validate_container_numbers' => 'boolean',
            'fifo_tolerance_days' => 'integer',
            'max_buried_days' => 'integer',
            'speed_history_days' => 'integer', 'speed_fast_monthly' => 'float', 'speed_slow_monthly' => 'float',
            'speed_fast_days' => 'integer', 'speed_slow_days' => 'integer',
            'floor_rack_threshold' => 'integer',
            'max_stack_height' => 'integer',
            'large_lot_min_cages' => 'integer',
            'room_storage_rules' => 'array',
            'margin_right_mm' => 'integer',
            'margin_bottom_mm' => 'integer',
            'margin_left_mm' => 'integer',
            'ppn_rate' => 'decimal:2',
            'dpp_numerator' => 'integer',
            'dpp_denominator' => 'integer',
            'copies_inbound_label' => 'integer',
            'copies_invoice' => 'integer',
            'copies_tanda_terima' => 'integer',
            'copies_surat_jalan' => 'integer',
        ];
    }

    public static function autoFillTare(): bool
    {
        return (bool) (static::forPrintConfig()?->auto_fill_tare ?? false);
    }

    /** Selalu ambil/bikin baris id=1; Pengaturan mengedit satu baris ini. */
    public static function current(): self
    {
        $setting = static::unguarded(fn () => static::firstOrCreate(['id' => 1]));

        // Baris yang baru dibuat belum membawa default kolom DB di memori
        // (ppn_rate dll) -- muat ulang supaya form/perhitungan tidak dapat null.
        return $setting->wasRecentlyCreated ? $setting->fresh() : $setting;
    }

    public static function partialWeightTolerancePercent(): float
    {
        return (float) (static::forPrintConfig()?->partial_weight_tolerance_percent ?? 10);
    }

    public static function skuCompletionHours(): int
    {
        return (int) (static::forPrintConfig()?->sku_completion_hours ?? 24);
    }

    public static function inboundLabelCopies(): int
    {
        return max(1, min(2, (int) (static::forPrintConfig()?->copies_inbound_label ?? 2)));
    }

    public static function containerValidationEnabled(): bool
    {
        return (bool) (static::forPrintConfig()?->validate_container_numbers ?? true);
    }

    public static function fifoToleranceDays(): int
    {
        return max(1, min(365, (int) (static::forPrintConfig()?->fifo_tolerance_days ?? 7)));
    }

    public static function maxBuriedDays(): int
    {
        return static::forPrintConfig()?->max_buried_days ?? 30;
    }

    public static function floorRackThreshold(): int
    {
        return max(1, min(10000, (int) (static::forPrintConfig()?->floor_rack_threshold ?? 3)));
    }

    public static function maxStackHeight(): int
    {
        return static::forPrintConfig()?->max_stack_height ?? static::DEFAULT_MAX_STACK_HEIGHT;
    }

    /** Read inside a transaction, before taking any location locks. */
    public static function lockedMaxStackHeight(): int
    {
        $singleton = static::whereKey(1)->sharedLock();
        $height = $singleton->value('max_stack_height');
        if ($height === null) {
            static::current();
            $height = $singleton->firstOrFail(['max_stack_height'])->max_stack_height;
        }

        return (int) $height;
    }

    /** Caller holds the singleton settings row lock before these floor locks. */
    public static function syncFloorCapacity(int $height): void
    {
        $floor = Location::query()->where('location_type', 'floor');
        (clone $floor)->orderBy('id')->lockForUpdate()->pluck('id');

        $occupancy = (clone $floor)->select('kode')
            ->withCount(['occupyingCages as occupied_count', 'pendingInboundCages as pending_count'])
            ->withMax('occupyingCages as top_level', 'stack_position');
        $conflict = DB::query()->fromSub($occupancy, 'floor_occupancy')
            ->whereRaw('occupied_count + pending_count > ? OR COALESCE(top_level, 0) + pending_count > ?', [$height, $height])
            ->orderBy('kode')->first();
        if ($conflict) {
            $required = max($conflict->occupied_count, $conflict->top_level ?? 0) + $conflict->pending_count;
            throw ValidationException::withMessages(['max_stack_height' => "Petak {$conflict->kode} membutuhkan minimal {$required} tingkat untuk tumpukan dan antrean peletakannya."]);
        }

        $floor->where(fn ($query) => $query->whereNull('kapasitas')->orWhere('kapasitas', '!=', $height))
            ->update(['kapasitas' => $height]);
    }

    public static function transitWarningMinutes(): int
    {
        return max(1, min(10080, (int) (static::forPrintConfig()?->transit_warning_minutes ?? 30)));
    }

    /**
     * Daftar lembar untuk satu dokumen: [1 => 'Asli', 2 => 'Arsip', ...].
     * Jumlah = copies_<dokumen> (min 1, maks 10); label ke-N diambil dari
     * daftar berkoma, kalau kurang dipakai "Salinan N".
     *
     * @param  'invoice'|'tanda_terima'|'surat_jalan'  $dokumen
     * @return array<int, string>
     */
    public function lembarFor(string $dokumen): array
    {
        $jumlah = max(1, min(10, (int) ($this->{'copies_'.$dokumen} ?? 1)));
        $labels = array_values(array_filter(array_map('trim', explode(',', (string) ($this->{'lembar_labels_'.$dokumen} ?? '')))));

        $lembar = [];
        for ($i = 1; $i <= $jumlah; $i++) {
            $lembar[$i] = $labels[$i - 1] ?? "Salinan {$i}";
        }

        return $lembar;
    }
}
