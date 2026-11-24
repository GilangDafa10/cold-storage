<?php

namespace App\Models;

use App\FifoMode;
use App\Services\MasterDataIdentity;
use App\Services\StorageZoneService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class Product extends Model
{
    use HasFactory;

    public const OUTBOUND_UNITS = ['dus' => 'Dus', 'kg' => 'kg', 'ton' => 'Ton'];

    protected static function booted(): void
    {
        static::saving(function (Product $product): void {
            validator($product->getAttributes(), [
                'shelf_life_days' => 'nullable|integer|min:1|max:36500',
                'berat_per_dus' => ['nullable', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            ])->validate();
            if ($product->exists && $product->isDirty('customer_id') && $product->hasReferences()) {
                throw ValidationException::withMessages(['customer_id' => 'Pelanggan tidak dapat diganti karena produk sudah dipakai oleh transaksi atau tarif.']);
            }
            if ($product->isDirty(['storage_category', 'halal_status'])) {
                validator($product->getAttributes(), [
                    'storage_category' => ['nullable', Rule::in(array_keys(StorageZoneService::CATEGORIES))],
                    'halal_status' => ['sometimes', Rule::in(array_keys(StorageZoneService::HALAL_STATUSES))],
                ])->validate();
                if ($product->storage_category === 'pork') {
                    if ($product->halal_status === 'halal') {
                        throw ValidationException::withMessages(['halal_status' => 'Kategori babi tidak dapat berstatus Halal.']);
                    }
                    $product->halal_status = 'non_halal';
                }
            }
            if (! $product->exists || $product->isDirty(['customer_id', 'kode'])) {
                MasterDataIdentity::validateSku((int) $product->customer_id, $product->kode, $product->id);
                $product->sku_identity = MasterDataIdentity::sku($product->kode);
            }
        });
    }

    protected $fillable = [
        'shelf_life_days',
        'is_temporary',
        'customer_id',
        'kode',
        'deskripsi',
        'brand',
        'tipe',
        'berat_per_dus',
        'uom',
        'pallet_denomination',
        'fifo_mode',
        'storage_category',
        'halal_status',
    ];

    protected function casts(): array
    {
        return [
            'is_temporary' => 'boolean',
            'shelf_life_days' => 'integer',
            'berat_per_dus' => 'decimal:2',
            'pallet_denomination' => 'integer',
            'fifo_mode' => FifoMode::class,
        ];
    }

    public function outboundUnit(): ?string
    {
        $unit = strtolower(trim((string) $this->uom));

        return ! $this->is_temporary && isset(self::OUTBOUND_UNITS[$unit]) ? $unit : null;
    }

    public function hasReferences(): bool
    {
        return Cage::where('product_id', $this->id)->exists()
            || OutboundLine::where('product_id', $this->id)->exists()
            || RateCard::where('product_id', $this->id)->exists();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
