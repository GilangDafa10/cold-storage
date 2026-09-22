<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PalletType extends Model
{
    use HasFactory;

    protected $fillable = [
        'nama',
        'letter_prefix',
        'tare_kg',
    ];

    protected function casts(): array
    {
        return [
            'tare_kg' => 'decimal:2',
        ];
    }
}
