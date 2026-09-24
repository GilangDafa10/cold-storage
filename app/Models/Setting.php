<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pengaturan aplikasi — single-row (selalu id=1), lihat migration
 * `create_settings_table` untuk konteks lengkap (Review #1 T-5).
 */
class Setting extends Model
{
    protected $fillable = [
        'company_name',
        'company_address',
        'company_npwp',
        'company_phone',
        'company_logo_path',
        'margin_top_mm',
        'margin_right_mm',
        'margin_bottom_mm',
        'margin_left_mm',
        'doc_prefix_inbound_order',
        'doc_prefix_outbound_order',
        'doc_prefix_invoice',
        'ppn_rate',
        'dpp_numerator',
        'dpp_denominator',
    ];

    protected function casts(): array
    {
        return [
            'margin_top_mm' => 'integer',
            'margin_right_mm' => 'integer',
            'margin_bottom_mm' => 'integer',
            'margin_left_mm' => 'integer',
            'ppn_rate' => 'decimal:2',
            'dpp_numerator' => 'integer',
            'dpp_denominator' => 'integer',
        ];
    }

    /**
     * Selalu ambil/bikin baris id=1 — halaman Pengaturan cuma pernah edit
     * satu baris ini, tidak ada CRUD banyak baris.
     */
    public static function current(): self
    {
        $setting = static::firstOrCreate(['id' => 1]);

        // Baris yang baru dibuat belum membawa default kolom DB di memori
        // (ppn_rate dll) -- muat ulang supaya form/perhitungan tidak dapat null.
        return $setting->wasRecentlyCreated ? $setting->fresh() : $setting;
    }
}
