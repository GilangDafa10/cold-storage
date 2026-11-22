<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class PalletType extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (PalletType $type): void {
            $type->kode = filled($type->kode) ? trim($type->kode) : null;
            validator($type->getAttributes(), [
                'kode' => ['nullable', 'string', 'max:255', Rule::unique('pallet_types', 'kode')->ignore($type->id)],
            ])->validate();
            validator($type->getAttributes(), [
                'physical_quantity' => 'nullable|integer|min:0|max:1000000',
                'dimensions_cm' => 'nullable|string|max:255',
                'notes' => 'nullable|string|max:5000',
                'tare_min_kg' => ['nullable', 'numeric', 'min:0', 'max:999999.99', 'decimal:0,2'],
                'tare_max_kg' => ['nullable', 'numeric', 'min:0', 'max:999999.99', 'decimal:0,2', ...(filled($type->getAttributes()['tare_min_kg'] ?? null) ? ['gte:tare_min_kg'] : [])],
                'tare_kg' => ['required', 'numeric', 'min:0', 'max:999999.99', 'decimal:0,2'],
            ])->validate();
        });
    }

    protected $fillable = [
        'kode', 'dimensions_cm', 'physical_quantity', 'notes',
        'nama',
        'letter_prefix',
        'asset_code_prefix',
        'tare_kg', 'tare_min_kg', 'tare_max_kg',
    ];

    protected function casts(): array
    {
        return [
            'tare_kg' => 'decimal:2', 'tare_min_kg' => 'decimal:2', 'tare_max_kg' => 'decimal:2',
            'physical_quantity' => 'integer',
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
