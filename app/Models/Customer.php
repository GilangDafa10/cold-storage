<?php

namespace App\Models;

use App\FifoMode;
use App\Services\ActivityLogger;
use App\Services\MasterDataIdentity;
use App\Services\StorageZoneService;
use App\UserRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class Customer extends Model
{
    use HasFactory;

    public const HANDLING_TIMINGS = [
        'first_invoice' => 'Invoice pertama setelah masuk',
        'on_exit' => 'Saat barang keluar',
    ];

    protected static function booted(): void
    {
        static::saving(function (Customer $customer): void {
            if ($customer->isDirty('default_pricing_type_id') && $customer->default_pricing_type_id !== null) {
                validator($customer->getAttributes(), [
                    'default_pricing_type_id' => [Rule::exists('pricing_types', 'id')
                        ->whereIn('billing_basis', PricingType::STORAGE_BASES)
                        ->where(fn ($query) => $query->whereIn('id', $customer->rateCards()->select('pricing_type_id')))],
                ], ['default_pricing_type_id.exists' => 'Pilih tarif penyimpanan yang sudah memiliki tarif untuk pelanggan ini.'])->validate();
            }
            validator($customer->getAttributes(), [
                'billing_email' => 'nullable|email|max:255',
                'payment_terms_days' => 'nullable|integer|min:0|max:3650',
                'withholds_pph23' => 'sometimes|boolean',
            ])->validate();
            $customer->handling_billing_timing ??= 'first_invoice';
            validator($customer->getAttributes(), ['handling_billing_timing' => ['required', Rule::in(array_keys(self::HANDLING_TIMINGS))]])->validate();
            if ($customer->isDirty('outbound_speed')) {
                if (auth()->user()) {
                    abort_unless(auth()->user()->is_active && auth()->user()->role === UserRole::SUPERVISOR, 403);
                }
                validator($customer->getAttributes(), ['outbound_speed' => ['nullable', Rule::in(array_keys(StorageZoneService::SPEEDS))]])->validate();
            }
            if (! $customer->exists || $customer->isDirty('nama')) {
                MasterDataIdentity::validateCustomer($customer->nama, $customer->id);
                $customer->name_identity = MasterDataIdentity::customer($customer->nama);
            }
        });
        static::updated(function (Customer $customer): void {
            if ($customer->wasChanged('outbound_speed')) {
                ActivityLogger::record('customer.outbound_speed', 'customers', $customer->id, [
                    'before' => $customer->getRawOriginal('outbound_speed'), 'after' => $customer->outbound_speed,
                ]);
            }
        });
    }

    protected $fillable = [
        'billing_email', 'payment_terms_days', 'withholds_pph23',
        'kode',
        'nama',
        'alamat',
        'npwp',
        'pic',
        'telp',
        'fifo_mode',
        'outbound_speed',
        'default_pricing_type_id',
        'handling_billing_timing',
    ];

    protected function casts(): array
    {
        return [
            'fifo_mode' => FifoMode::class,
            'payment_terms_days' => 'integer', 'withholds_pph23' => 'boolean',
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

    public function latestSpeedReview(): HasOne
    {
        return $this->hasOne(CustomerSpeedReview::class)->latestOfMany();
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
