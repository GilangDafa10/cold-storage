<?php

namespace App\Services;

use App\Models\Cage;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Revisi P3-9: nomor "Code" cage = tanggal.SKU.no palet.lokasi.qty
 * (contoh 18/8/2026.HQ 45.001.4K.35). Dibuat SEKALI saat putaway (lokasi baru
 * diketahui saat itu) dan dibekukan -- qty tidak ikut berubah karena partial
 * pick. Format diatur di Pengaturan (template bertoken), bukan hardcode.
 *
 * Nomor palet urut per HARI (berdasarkan tgl_masuk), semua customer/SKU
 * digabung. Harus dipanggil di dalam DB::transaction (kunci advisory Postgres
 * terlepas otomatis di akhir transaksi).
 */
class CageCodeGenerator
{
    public const TOKENS = ['{tgl}', '{sku}', '{no}', '{lokasi}', '{qty}'];

    public function assign(Cage $cage): Cage
    {
        if ($cage->nomor_code) {
            return $cage;
        }

        $setting = Setting::current();
        $tanggal = Carbon::parse($cage->tgl_masuk ?? now())->startOfDay();
        $key = $tanggal->toDateString();

        if (DB::getDriverName() === 'pgsql') {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['cage_code:'.$key]);
        }

        $urut = (int) Cage::whereDate('code_tanggal', $key)->max('code_urut') + 1;

        $cage->loadMissing(['product', 'location']);

        $code = $this->render($setting, [
            '{tgl}' => $tanggal->format($setting->code_date_format ?: 'j/n/Y'),
            '{sku}' => $cage->product->kode,
            '{no}' => str_pad((string) $urut, max(1, (int) $setting->code_no_digits), '0', STR_PAD_LEFT),
            '{lokasi}' => $cage->location->chamber,
            '{qty}' => (string) $cage->jumlah_dus_awal,
        ]);

        $cage->forceFill([
            'nomor_code' => $code,
            'code_tanggal' => $key,
            'code_urut' => $urut,
        ])->save();

        return $cage;
    }

    /**
     * @param  array<string, string>  $values
     */
    private function render(Setting $setting, array $values): string
    {
        $format = $setting->code_format ?: '{tgl}.{sku}.{no}.{lokasi}.{qty}';

        return strtr($format, $values);
    }

    /** Validasi template: wajib memuat {no}, tidak boleh token asing. */
    public static function formatError(?string $format): ?string
    {
        $format = (string) $format;

        if (! str_contains($format, '{no}')) {
            return 'Format wajib memuat {no} (nomor palet urut per hari).';
        }

        preg_match_all('/\{[^}]*\}/', $format, $m);
        $asing = array_diff($m[0], self::TOKENS);

        return $asing ? 'Token tidak dikenal: '.implode(', ', $asing).'. Yang tersedia: '.implode(' ', self::TOKENS) : null;
    }
}
