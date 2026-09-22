<?php

namespace App\Models;

use App\CageStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cage extends Model
{
    use HasFactory;

    protected $fillable = [
        'cage_id',
        'barcode',
        'inbound_id',
        'product_id',
        'customer_id',
        'jumlah_dus_awal',
        'jumlah_dus_sisa',
        'pallet_type_id',
        'gross_kg',
        'tare_kg',
        'net_kg',
        'lot_no',
        'expiry_date',
        'location_id',
        'status',
        'stock_status',
        'tgl_masuk',
        'tgl_keluar',
        'tgl_tertagih_sampai',
    ];

    protected function casts(): array
    {
        return [
            'status' => CageStatus::class,
            'expiry_date' => 'date',
            'tgl_masuk' => 'date',
            'tgl_keluar' => 'date',
            'tgl_tertagih_sampai' => 'date',
            'gross_kg' => 'decimal:2',
            'tare_kg' => 'decimal:2',
            'net_kg' => 'decimal:2',
        ];
    }

    public function inboundOrder(): BelongsTo
    {
        return $this->belongsTo(InboundOrder::class, 'inbound_id');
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

    public function picks(): HasMany
    {
        return $this->hasMany(Pick::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function billingPeriods(): HasMany
    {
        return $this->hasMany(BillingPeriod::class);
    }

    /**
     * Posisi cage ini di antara "saudara"-nya yang lahir dari Inbound Order
     * yang sama, urut berdasarkan id (= urutan dibuat) — dipakai Label Cage
     * untuk info "Cage ke- N/Total" (2026-08-27, permintaan pemilik proyek).
     * Bukan kolom baru di skema, murni dihitung on-the-fly dari relasi yang
     * sudah ada. Cage tanpa inbound_id (semestinya tidak pernah terjadi di
     * alur normal Penimbangan) dianggap posisi 1/1, bukan error.
     *
     * @return array{0: int, 1: int} [posisi (1-based), total]
     */
    public function positionAmongInboundSiblings(): array
    {
        if (! $this->inbound_id) {
            return [1, 1];
        }

        $siblingIds = static::where('inbound_id', $this->inbound_id)->orderBy('id')->pluck('id');
        $position = $siblingIds->search($this->id);

        return [$position === false ? 1 : $position + 1, $siblingIds->count()];
    }
}
