<?php

namespace App\Models;

use App\CageAssetKondisi;
use App\CageStatus;
use App\Services\ActivityLogger;
use App\UserRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Aset cage fisik PERMANEN (revisi P0 Item 1, 2026-09-22) — dipisah dari
 * isi/stok (`Cage`, lihat komentar model itu). Satu baris di sini = satu
 * cage fisik di gudang, dibuat SEKALI (registrasi/generate massal), dipakai
 * ulang lintas banyak siklus inbound-outbound sepanjang umur fisiknya.
 */
class CageAsset extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (CageAsset $asset): void {
            validator($asset->getAttributes(), ['notes' => 'nullable|string|max:5000'])->validate();
            if ($asset->isDirty('individual_tare_kg')) {
                validator($asset->getAttributes(), ['individual_tare_kg' => 'nullable|numeric|min:0|max:99999999.99|decimal:0,2'])->validate();
                if ($asset->exists || $asset->individual_tare_kg !== null) {
                    abort_unless(auth()->user()?->is_active && auth()->user()?->role === UserRole::SUPERVISOR, 403);
                }
            }
            if ($asset->isDirty('owner_customer_id')) {
                validator($asset->getAttributes(), ['owner_customer_id' => 'nullable|integer|exists:customers,id'])->validate();
            }
            if ($asset->isDirty(['kode', 'barcode'])) {
                $rules = ['required', 'string', 'max:255', 'regex:/^[\x20-\x7E]+$/'];
                validator($asset->getAttributes(), ['kode' => $rules, 'barcode' => $rules])->validate();
                foreach (['kode', 'barcode'] as $field) {
                    if (preg_match('/^R\d{8}$/', (string) $asset->$field)) {
                        throw ValidationException::withMessages([$field => 'Awalan R dengan 8 angka khusus nomor penerimaan stok. Gunakan kode aset lain.']);
                    }
                    if (static::whereKeyNot($asset->id ?? 0)->where(fn ($q) => $q->where('kode', $asset->$field)->orWhere('barcode', $asset->$field))->exists()) {
                        throw ValidationException::withMessages([$field => 'Kode atau barcode sudah digunakan oleh aset lain.']);
                    }
                }
            }
        });
        static::created(function (CageAsset $asset): void {
            if ($asset->individual_tare_kg !== null) {
                ActivityLogger::record('cage_asset.tare', 'cage_assets', $asset->id, [
                    'cage_code' => $asset->kode, 'before_kg' => null, 'after_kg' => $asset->individual_tare_kg,
                ]);
            }
        });
        static::updated(function (CageAsset $asset): void {
            if ($asset->wasChanged('individual_tare_kg')) {
                ActivityLogger::record('cage_asset.tare', 'cage_assets', $asset->id, [
                    'cage_code' => $asset->kode, 'before_kg' => $asset->getRawOriginal('individual_tare_kg') === null ? null : (float) $asset->getRawOriginal('individual_tare_kg'),
                    'after_kg' => $asset->individual_tare_kg,
                ]);
            }
            if ($asset->wasChanged('owner_customer_id')) {
                ActivityLogger::record('cage_asset.owner', 'cage_assets', $asset->id, [
                    'cage_code' => $asset->kode, 'before_customer_id' => $asset->getRawOriginal('owner_customer_id'),
                    'after_customer_id' => $asset->owner_customer_id,
                ]);
            }
        });
    }

    /** Use the same asset lock as intake, so an owner cannot change during filling. */
    public function save(array $options = []): bool
    {
        // Validate raw input before isDirty() asks the decimal cast to compare it.
        if (array_key_exists('individual_tare_kg', $this->getAttributes())) {
            validator($this->getAttributes(), ['individual_tare_kg' => 'nullable|numeric|min:0|max:99999999.99|decimal:0,2'])->validate();
        }
        if (! $this->exists) {
            return DB::transaction(fn (): bool => parent::save($options));
        }
        if (! $this->isDirty(['owner_customer_id', 'kode', 'barcode', 'individual_tare_kg'])) {
            return parent::save($options);
        }

        return DB::transaction(function () use ($options): bool {
            $current = static::whereKey($this->id)->lockForUpdate()->firstOrFail();
            if ($this->isDirty('individual_tare_kg')) {
                if ($current->individual_tare_kg !== $this->getOriginal('individual_tare_kg')) {
                    throw ValidationException::withMessages(['individual_tare_kg' => 'Tare aset sudah berubah. Muat ulang sebelum menyimpan.']);
                }
                if ($current->hasActiveContents()) {
                    throw ValidationException::withMessages(['individual_tare_kg' => 'Tare individual hanya dapat diubah saat aset kosong.']);
                }
            }
            if ($this->isDirty('owner_customer_id') && $current->owner_customer_id !== $this->getOriginal('owner_customer_id')) {
                throw ValidationException::withMessages(['owner_customer_id' => 'Pemilik aset sudah berubah. Muat ulang sebelum menyimpan.']);
            }
            if ($this->isDirty('owner_customer_id') && $current->hasActiveContents()) {
                throw ValidationException::withMessages(['owner_customer_id' => 'Pemilik tidak dapat diubah saat aset masih berisi barang.']);
            }
            if ($this->isDirty(['kode', 'barcode']) && $current->cages()->exists()) {
                throw ValidationException::withMessages(['kode' => 'Kode dan barcode aset yang sudah digunakan tidak dapat diubah.']);
            }

            return parent::save($options);
        });
    }

    protected $fillable = [
        'notes',
        'kode',
        'barcode',
        'pallet_type_id',
        'nomor_lama',
        'kondisi',
        'owner_customer_id',
        'is_untagged_pallet',
        'individual_tare_kg',
    ];

    protected $attributes = [
        'kondisi' => 'baik',
    ];

    protected function casts(): array
    {
        return [
            'kondisi' => CageAssetKondisi::class,
            'owner_customer_id' => 'integer',
            'is_untagged_pallet' => 'boolean',
            'individual_tare_kg' => 'decimal:2',
        ];
    }

    /** New C/P identities and the legacy permanent tags remain valid. */
    public const KODE_PATTERN = '/^(?:[CP]\d{5}|[A-HJ-NP-Z]-\d{4}|P-\d{6})$/';

    public function defaultTareKg(): float
    {
        return (float) ($this->individual_tare_kg ?? $this->palletType->tare_kg);
    }

    public function palletType(): BelongsTo
    {
        return $this->belongsTo(PalletType::class);
    }

    /** NULL means Kent; a customer-owned asset is exclusive to that customer. */
    public function ownerCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'owner_customer_id');
    }

    public function ownerLabel(): string
    {
        return $this->owner_customer_id ? ($this->ownerCustomer?->nama ?? 'Customer tidak tersedia') : 'Kent';
    }

    public function allowsCustomer(int $customerId): bool
    {
        return $this->owner_customer_id === null || $this->owner_customer_id === $customerId;
    }

    public function hasActiveContents(): bool
    {
        return $this->cages()->where('status', '!=', CageStatus::OUT->value)->exists();
    }

    public function inboundLabelCopies(): int
    {
        return $this->is_untagged_pallet ? 2 : Setting::inboundLabelCopies();
    }

    public function cages(): HasMany
    {
        return $this->hasMany(Cage::class);
    }
}
