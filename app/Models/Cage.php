<?php

namespace App\Models;

use App\CageStatus;
use App\Services\OperationalDataQuery;
use App\Services\ReceiptNumberGenerator;
use App\Support\OutboundTaskStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Cage extends Model
{
    use HasFactory;

    public function save(array $options = []): bool
    {
        if ($this->exists && ! $this->isDirty(['cage_asset_id', 'customer_id'])) {
            return parent::save($options);
        }

        return DB::transaction(function () use ($options): bool {
            // Serialize assignment with ownership edits, including callers outside the intake screen.
            CageAsset::whereKey($this->cage_asset_id)->lockForUpdate()->first();

            return parent::save($options);
        });
    }

    protected static function booted(): void
    {
        static::saving(function (Cage $cage): void {
            if (! $cage->exists || $cage->isDirty(['cage_asset_id', 'customer_id'])) {
                $asset = CageAsset::find($cage->cage_asset_id);
                if ($asset && ! $asset->allowsCustomer((int) $cage->customer_id)) {
                    throw ValidationException::withMessages(['cage_asset_id' => 'Aset milik '.$asset->ownerLabel().' tidak boleh dipakai untuk barang customer lain.']);
                }
            }
        });
        // Billing C2b: `tgl_keluar` = tanggal cage KELUAR dari gudang, dipakai
        // penagihan (sewa berhenti). Keputusan user: saat GATE-OUT. Satu titik
        // untuk semua jalur yang membuat cage OUT (gate-out, dan pick terakhir
        // pada cage PARTIAL yang langsung OUT tanpa gate-out) -- isi sekali,
        // jangan menimpa nilai yang sudah ada.
        // Billing C5 (KB3): pricing type cage default dari customer bila tidak diisi.
        static::creating(function (Cage $cage) {
            $cage->receipt_number = app(ReceiptNumberGenerator::class)->generate();
            if ($cage->pricing_type_id === null && $cage->customer_id) {
                $cage->pricing_type_id = Customer::whereKey($cage->customer_id)->value('default_pricing_type_id');
            }
        });

        static::updating(function (Cage $cage) {
            if ($cage->isDirty('receipt_number')) {
                throw ValidationException::withMessages(['receipt_number' => 'Nomor penerimaan tidak dapat diubah selama siklus stok.']);
            }
            if ($cage->isDirty('status') && $cage->status === CageStatus::OUT && blank($cage->tgl_keluar)) {
                $cage->tgl_keluar = now()->toDateString();
            }
        });
    }

    protected $fillable = [
        'cage_asset_id',
        'inbound_id',
        'product_id',
        'customer_id',
        'jumlah_dus_awal',
        'jumlah_dus_sisa',
        'pallet_type_id',
        'gross_kg',
        'tare_kg',
        'tare_alasan',
        'inbound_weight_variance_reason',
        'net_kg',
        'lot_no',
        'expiry_date',
        'location_id',
        'planned_location_id',
        'planned_location_code',
        'intake_token',
        'intake_payload_hash',
        'intake_user_id',
        'status',
        'stock_status',
        'tgl_masuk',
        'tgl_keluar',
        'tgl_tertagih_sampai',
        'pricing_type_id',
        'nomor_code',
        'code_tanggal',
        'code_urut',
        'placed_at',
        'return_pending_at',
        'in_transit_at',
        'putaway_user_id',
        'putaway_claim_token',
        'putaway_claimed_at',
        'putaway_device_id',
        'putaway_snapshot_hash',
        'stack_position',
    ];

    protected $attributes = ['label_revision' => 1];

    public function scopeAwaitingPlacement(Builder $query): void
    {
        $query->where(fn (Builder $cages) => $cages->where('status', CageStatus::PENDING)
            ->orWhere(fn (Builder $returns) => $returns->where('status', CageStatus::PARTIAL)->whereNotNull('return_pending_at')));
    }

    public function scopeAwaitingSkuCompletion(Builder $query): void
    {
        $query->whereHas('product', fn (Builder $products) => $products->where('is_temporary', true))
            ->whereIn('status', [CageStatus::PENDING, CageStatus::STORED, CageStatus::PARTIAL]);
    }

    /** Use the recorded receipt time, not the editable, date-only stock arrival. */
    public function skuCompletionAgeMinutes(): ?int
    {
        return $this->created_at ? max(0, (int) $this->created_at->diffInMinutes(now(), false)) : null;
    }

    public function skuCompletionOverdue(): bool
    {
        return $this->created_at !== null && $this->created_at->lte(now()->subHours(Setting::skuCompletionHours()));
    }

    protected function casts(): array
    {
        return [
            'label_revision' => 'integer',
            'status' => CageStatus::class,
            'expiry_date' => 'date',
            'tgl_masuk' => 'date',
            'tgl_keluar' => 'date',
            'tgl_tertagih_sampai' => 'date',
            'code_tanggal' => 'date',
            'gross_kg' => 'decimal:2',
            'tare_kg' => 'decimal:2',
            'net_kg' => 'decimal:2',
            'placed_at' => 'datetime',
            'return_pending_at' => 'datetime',
            'in_transit_at' => 'datetime',
            'putaway_claimed_at' => 'datetime',
            'stack_position' => 'integer',
        ];
    }

    public function putawayUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'putaway_user_id');
    }

    public function inboundOrder(): BelongsTo
    {
        return $this->belongsTo(InboundOrder::class, 'inbound_id');
    }

    public function cageAsset(): BelongsTo
    {
        return $this->belongsTo(CageAsset::class);
    }

    public function scanCodes(): array
    {
        return array_values(array_unique(array_filter([$this->cage_id, $this->barcode, $this->receipt_number])));
    }

    public function labelBarcode(): string
    {
        return $this->receipt_number ?: $this->barcode;
    }

    /**
     * Revisi P0 Item 1 (2026-09-22): `cage_id`/`barcode` bukan lagi kolom
     * asli di tabel ini (pindah ke `cage_assets` -- identitas permanen,
     * lihat komentar migration replace_cage_identity_with_cage_asset_id).
     * Accessor READ-ONLY ini SENGAJA dipertahankan supaya kode lama yang
     * baca `$cage->cage_id`/`$cage->barcode` (deskripsi invoice, label,
     * laporan, dll -- puluhan titik pakai di seluruh app) tetap jalan
     * tanpa perlu diubah satu-satu; titik yang MENULIS ke kolom ini harus
     * pindah ke `cage_asset_id` (sudah tidak ada di $fillable, mass-
     * assignment ke 'cage_id'/'barcode' diam-diam diabaikan, bukan error).
     */
    public function getCageIdAttribute(): ?string
    {
        return $this->cageAsset?->kode;
    }

    public function getBarcodeAttribute(): ?string
    {
        return $this->cageAsset?->barcode;
    }

    public function pricingType(): BelongsTo
    {
        return $this->belongsTo(PricingType::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function palletType(): BelongsTo
    {
        return $this->belongsTo(PalletType::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function plannedLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'planned_location_id');
    }

    public function isInTransit(): bool
    {
        return $this->location_id === null
            && in_array($this->status, [CageStatus::STORED, CageStatus::PARTIAL], true)
            && ($this->in_transit_at !== null || $this->return_pending_at !== null);
    }

    public function operationalStatusLabel(): string
    {
        if (! $this->isInTransit()) {
            return $this->status->label();
        }

        if ($this->return_pending_at !== null) {
            return 'Menunggu peletakan kembali';
        }

        return $this->awaitingAdminWeighPicks->isNotEmpty() ? OutboundTaskStatus::WEIGH : 'Di transit';
    }

    public function awaitingAdminWeighPicks(): HasMany
    {
        return $this->picks()->whereIn('picks.id', OperationalDataQuery::awaitingAdminWeigh()->select('pick_id'));
    }

    /**
     * Sisa dus yang BENAR-BENAR bisa dijanjikan ke order baru (kolom
     * "QTY Available" Laporan Stock by Location -- layar, Excel & PDF
     * semuanya lewat sini, satu sumber hitungan).
     *
     * = jumlah_dus_sisa (QTY On Hand) - dus_rencana pick yang BELUM discan.
     * Pick yang SUDAH discan TIDAK dikurangkan lagi: PartialPickService
     * sudah menurunkan jumlah_dus_sisa saat scan pick, mengurangkannya
     * lagi = terpotong dua kali. Stok Hold/Damaged selalu 0. Alokasi yang
     * melebihi on-hand (FifoService belum memblokir cage yang sudah
     * dijanjikan ke order lain) ditampilkan 0, bukan negatif.
     *
     * Pakai scopeWithAllocatedDus() di query laporan supaya tidak N+1;
     * tanpa itu jatuh ke query sendiri per record.
     */
    public function getQtyAvailableAttribute(): ?int
    {
        if ($this->jumlah_dus_sisa === null) {
            return null;
        }
        if ($this->stock_status !== 'Normal') {
            return 0;
        }

        $allocated = array_key_exists('allocated_dus', $this->attributes)
            ? (int) $this->attributes['allocated_dus']
            : (int) $this->picks()->whereNull('picked_at')->sum('dus_rencana');

        return max(0, (int) $this->jumlah_dus_sisa - $allocated);
    }

    public function getKgAvailableAttribute(): ?float
    {
        if ($this->jumlah_dus_sisa !== null) {
            return null;
        }
        if ($this->stock_status !== 'Normal') {
            return 0.0;
        }
        $allocated = array_key_exists('allocated_kg', $this->attributes)
            ? (float) $this->attributes['allocated_kg']
            : (float) $this->picks()->whereNull('picked_at')->sum('net_kg_rencana');

        return round(max(0, (float) $this->net_kg - $allocated), 2);
    }

    public function getAvailableQuantityAttribute(): int|float
    {
        return $this->jumlah_dus_sisa === null ? $this->kg_available : $this->qty_available;
    }

    public function scopeWithAllocatedKg($query): void
    {
        $query->withSum(['picks as allocated_kg' => fn ($q) => $q->whereNull('picked_at')], 'net_kg_rencana');
    }

    /** @param  Builder<Cage>  $query */
    public function scopeWithAllocatedDus($query): void
    {
        $query->withSum(['picks as allocated_dus' => fn ($q) => $q->whereNull('picked_at')], 'dus_rencana');
    }

    public function picks(): HasMany
    {
        return $this->hasMany(Pick::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * Berat masuk per siklus, bukan saldo net_kg yang berubah saat pick.
     * Fallback untuk data tanpa IN: saldo sekarang + seluruh OUT tercatat.
     * Expression ini dipakai juga oleh agregat order, sehingga tidak N+1.
     */
    public static function inboundNetKgExpression(): Expression
    {
        return DB::raw("(SELECT COALESCE(
            SUM(CASE WHEN stock_movements.tipe = 'IN' THEN stock_movements.net_kg END),
            cages.net_kg + COALESCE(SUM(CASE WHEN stock_movements.tipe = 'OUT' THEN stock_movements.net_kg END), 0)
        ) FROM stock_movements WHERE stock_movements.cage_id = cages.id)");
    }

    public function scopeWithInboundWeight(Builder $query): void
    {
        if ($query->getQuery()->columns === null) {
            $query->select('cages.*');
        }

        $query->selectRaw(static::inboundNetKgExpression()->getValue($query->getQuery()->getGrammar()).' as inbound_net_kg');
    }

    public function getInboundNetKgAttribute($value): float
    {
        if ($value !== null) {
            return (float) $value;
        }

        return (float) static::query()->withInboundWeight()->whereKey($this->id)->value('inbound_net_kg');
    }

    public function getInboundGrossKgAttribute(): float
    {
        return round($this->inbound_net_kg + (float) $this->tare_kg, 2);
    }

    public function scopeExpiredStock(Builder $query): void
    {
        $query->whereIn('status', [CageStatus::STORED, CageStatus::PARTIAL, CageStatus::PICKED])
            ->where(fn ($q) => $q->where('jumlah_dus_sisa', '>', 0)
                ->orWhere(fn ($weight) => $weight->whereNull('jumlah_dus_sisa')->where('net_kg', '>', 0)))
            ->whereDate('expiry_date', '<', today());
    }

    public function billingPeriods(): HasMany
    {
        return $this->hasMany(BillingPeriod::class);
    }
}
