<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PalletType extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (PalletType $type): void {
            validator($type->getAttributes(), [
                'tare_kg' => ['required', 'numeric', 'min:0', 'max:999999.99', 'decimal:0,2'],
            ])->validate();
        });
    }

    protected $fillable = [
        'nama',
        'letter_prefix',
        'asset_code_prefix',
        'tare_kg',
    ];

    protected function casts(): array
    {
        return [
            'tare_kg' => 'decimal:2',
        ];
    }

    public function mapShape(): string
    {
        $name = mb_strtolower($this->nama ?? '');

        return match (true) {
            str_contains($name, 'kayu'), str_contains($name, 'wood') => 'wood',
            str_contains($name, 'plastik'), str_contains($name, 'plastic') => 'plastic',
            str_contains($name, 'cage'), str_contains($name, 'besi'), str_contains($name, 'metal') => 'metal',
            default => 'neutral',
        };
    }

    public function assetCodePrefix(): ?string
    {
        return $this->asset_code_prefix;
    }
}
