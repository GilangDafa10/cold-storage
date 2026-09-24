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
        'copies_invoice',
        'copies_tanda_terima',
        'copies_surat_jalan',
        'lembar_labels_invoice',
        'lembar_labels_tanda_terima',
        'lembar_labels_surat_jalan',
        'code_format',
        'code_date_format',
        'code_no_digits',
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
            'copies_invoice' => 'integer',
            'copies_tanda_terima' => 'integer',
            'copies_surat_jalan' => 'integer',
            'code_no_digits' => 'integer',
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

    /**
     * Daftar lembar untuk satu dokumen: [1 => 'Asli', 2 => 'Arsip', ...].
     * Jumlah = copies_<dokumen> (min 1, maks 10); label ke-N diambil dari
     * daftar berkoma, kalau kurang dipakai "Salinan N".
     *
     * @param  'invoice'|'tanda_terima'|'surat_jalan'  $dokumen
     * @return array<int, string>
     */
    public function lembarFor(string $dokumen): array
    {
        $jumlah = max(1, min(10, (int) ($this->{'copies_'.$dokumen} ?? 1)));
        $labels = array_values(array_filter(array_map('trim', explode(',', (string) ($this->{'lembar_labels_'.$dokumen} ?? '')))));

        $lembar = [];
        for ($i = 1; $i <= $jumlah; $i++) {
            $lembar[$i] = $labels[$i - 1] ?? "Salinan {$i}";
        }

        return $lembar;
    }
}
