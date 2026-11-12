<?php

namespace App\Models;

use App\CageAssetKondisi;
use App\CageStatus;
use App\Services\ActivityLogger;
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
            if ($asset->isDirty('owner_customer_id')) {
                validator($asset->getAttributes(), ['owner_customer_id' => 'nullable|integer|exists:customers,id'])->validate();
            }
            if ($asset->isDirty(['kode', 'barcode'])) {
                $rules = ['required', 'string', 'max:255', 'regex:/^[\x20-\x7E]+$/'];
                validator($asset->getAttributes(), ['kode' => $rules, 'barcode' => $rules])->validate();
                foreach (['kode', 'barcode'] as $field) {
                    if (static::whereKeyNot($asset->id ?? 0)->where(fn ($q) => $q->where('kode', $asset->$field)->orWhere('barcode', $asset->$field))->exists()) {
                        throw ValidationException::withMessages([$field => 'Kode atau barcode sudah digunakan oleh aset lain.']);
                    }
                }
            }
        });
        static::updated(function (CageAsset $asset): void {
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
        if (! $this->exists || ! $this->isDirty(['owner_customer_id', 'kode', 'barcode'])) {
            return parent::save($options);
        }

        return DB::transaction(function () use ($options): bool {
            $current = static::whereKey($this->id)->lockForUpdate()->firstOrFail();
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
        'kode',
        'barcode',
        'pallet_type_id',
        'nomor_lama',
        'kondisi',
        'owner_customer_id',
        'is_untagged_pallet',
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
        ];
    }

    /**
     * Format Cage ID permanen: {huruf jenis palet}-{4 digit}, mis. "A-0001".
     * Huruf sengaja exclude I/O/Q (tertukar dengan angka 1/0) — divalidasi
     * di sumbernya (PalletTypeResource::letter_prefix), bukan di sini.
     * Dipakai di titik scan untuk langsung tolak format yang tidak cocok
     * (mis. salah scan kode lokasi ke kolom cage) sebelum query ke DB.
     */
    public const KODE_PATTERN = '/^[A-HJ-NP-Z]-\d{4}$/';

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
