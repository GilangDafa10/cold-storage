<?php

namespace App\Models;

use App\FifoMode;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    use HasFactory;

    protected $fillable = [
        'kode',
        'nama',
        'alamat',
        'npwp',
        'pic',
        'telp',
        'biaya_plugin',
        'biaya_overtime',
        'fifo_mode',
    ];

    protected function casts(): array
    {
        return [
            'biaya_plugin' => 'decimal:2',
            'biaya_overtime' => 'decimal:2',
            'fifo_mode' => FifoMode::class,
        ];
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
