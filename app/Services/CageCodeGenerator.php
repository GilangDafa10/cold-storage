<?php

namespace App\Services;

use App\Models\Cage;
use App\Models\Setting;
use Carbon\Carbon;

/**
 * Revisi P3-9: nomor "Code" cage = tanggal.SKU.no palet.lokasi.qty
 * (contoh 18/8/2026.HQ 45.001.4K.35). Dibuat SEKALI saat putaway (lokasi baru
 * diketahui saat itu) dan dibekukan -- qty tidak ikut berubah karena partial
 * pick. Format diatur di Pengaturan (template bertoken), bukan hardcode.
 *
 * Bagian nomor palet = kode Cage Asset (identitas fisik permanen, sudah
 * unik) -- revisi user 2026-09-24, menggantikan nomor urut per hari (versi
 * awal P3-9). Code lama yang sudah terbentuk dengan nomor urut TIDAK
 * dihitung ulang (dibekukan).
 */
class CageCodeGenerator
{
    // {cage} = kode Cage Asset (nomor palet fisik, mis. A-0007). {no} = alias
    // {cage} (dipertahankan supaya format lama yang tersimpan tidak rusak).
    public const TOKENS = ['{tgl}', '{sku}', '{cage}', '{no}', '{lokasi}', '{qty}'];

    public function assign(Cage $cage): Cage
    {
        if ($cage->nomor_code) {
            return $cage;
        }

        $setting = Setting::current();
        $tanggal = Carbon::parse($cage->tgl_masuk ?? now())->startOfDay();
        $cage->loadMissing(['product', 'location', 'cageAsset']);

        $code = $this->render($setting, [
            '{tgl}' => $tanggal->format($setting->code_date_format ?: 'j/n/Y'),
            '{sku}' => $cage->product->kode,
            '{cage}' => $cage->cageAsset->kode,
            '{no}' => $cage->cageAsset->kode,
            '{lokasi}' => $cage->location->chamber,
            '{qty}' => (string) $cage->jumlah_dus_awal,
        ]);

        $cage->forceFill([
            'nomor_code' => $code,
        ])->save();

        return $cage;
    }

    /** Print the current balance without rewriting the historical invoice Code. */
    public function forLabel(Cage $cage): ?string
    {
        if (! $cage->nomor_code) {
            return null;
        }

        $setting = Setting::current();
        $cage->loadMissing(['product', 'location', 'plannedLocation', 'cageAsset']);
        $quantity = $cage->jumlah_dus_sisa === null
            ? rtrim(rtrim(number_format((float) $cage->net_kg, 2, '.', ''), '0'), '.')
            : (string) $cage->jumlah_dus_sisa;

        return $this->render($setting, [
            '{tgl}' => Carbon::parse($cage->tgl_masuk)->format($setting->code_date_format ?: 'j/n/Y'),
            '{sku}' => $cage->product->kode,
            '{cage}' => $cage->cageAsset->kode,
            '{no}' => $cage->cageAsset->kode,
            '{lokasi}' => $cage->location?->chamber ?? $cage->plannedLocation?->chamber ?? '—',
            '{qty}' => $quantity,
        ]);
    }

    /**
     * @param  array<string, string>  $values
     */
    private function render(Setting $setting, array $values): string
    {
        $format = $setting->code_format ?: '{tgl}.{sku}.{cage}.{lokasi}.{qty}';

        return strtr($format, $values);
    }

    /** Validasi template: wajib memuat {no}, tidak boleh token asing. */
    public static function formatError(?string $format): ?string
    {
        $format = (string) $format;

        if (! str_contains($format, '{cage}') && ! str_contains($format, '{no}')) {
            return 'Format wajib memuat {cage} (kode cage / nomor palet).';
        }

        preg_match_all('/\{[^}]*\}/', $format, $m);
        $asing = array_diff($m[0], self::TOKENS);

        return $asing ? 'Token tidak dikenal: '.implode(', ', $asing).'. Yang tersedia: '.implode(' ', self::TOKENS) : null;
    }
}
