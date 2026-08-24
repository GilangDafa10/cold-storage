<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Location extends Model
{
    use HasFactory;

    protected $fillable = [
        'kode',
        'chamber',
        'baris',
        'level',
        'kapasitas',
        'status',
    ];

    public function cages(): HasMany
    {
        return $this->hasMany(Cage::class);
    }

    protected function casts(): array
    {
        return [
            'kapasitas' => 'integer',
        ];
    }
}
