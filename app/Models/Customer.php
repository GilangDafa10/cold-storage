<?php

namespace App\Models;

use App\FifoMode;
use App\Services\MasterDataIdentity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class Customer extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (Customer $customer): void {
            if (! $customer->exists || $customer->isDirty('nama')) {
                MasterDataIdentity::validateCustomer($customer->nama, $customer->id);
                $customer->name_identity = MasterDataIdentity::customer($customer->nama);
            }
        });
    }

    protected $fillable = [
        'kode',
        'nama',
        'alamat',
        'npwp',
        'pic',
        'telp',
        'fifo_mode',
        'default_pricing_type_id',
    ];

    protected function casts(): array
    {
        return [
            'fifo_mode' => FifoMode::class,
        ];
    }

    public function defaultPricingType(): BelongsTo
    {
        return $this->belongsTo(PricingType::class, 'default_pricing_type_id');
    }

    /**
     * Billing C5: tipe STORAGE (period_based / per_event_per_day) yang punya
     * rate card untuk customer ini -- satu-satunya yang boleh dipilih sebagai
     * pricing type sebuah cage (tanpa rate card = cage tidak akan tertagih).
     *
     * @return Collection<int, PricingType>
     */
    public function storagePricingTypes(): Collection
    {
        return PricingType::whereIn('billing_basis', PricingType::STORAGE_BASES)
            ->whereIn('id', $this->rateCards()->select('pricing_type_id'))
            ->orderBy('id')
            ->get();
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function rateCards(): HasMany
    {
        return $this->hasMany(RateCard::class);
    }

    public function cages(): HasMany
    {
        return $this->hasMany(Cage::class);
    }
}
