<?php

namespace App\Services\Billing;

use Illuminate\Support\Carbon;

/**
 * Billing C4: kunci "buku besar" anti-dobel-tagih untuk baris invoice
 * otomatis (invoice_lines.ledger_key, UNIQUE). Sebuah sumber tagihan (periode
 * sewa sebuah cage, satu movement, satu order) hanya boleh muncul di SATU
 * baris invoice, apa pun invoice/bulannya.
 *
 * Sengaja KUNCI TUNGGAL (bukan unique index gabungan beberapa kolom): di
 * Postgres/SQLite NULL dianggap berbeda pada unique index, sehingga index
 * gabungan yang salah satu kolomnya NULL (mis. stock_movement_id pada baris
 * sewa bulanan) tidak melindungi apa pun. Baris manual = kunci NULL (tidak
 * pernah bentrok).
 *
 * pricing_type TIDAK masuk kunci: satu cage ditagih di SATU pricing type
 * (R8); memasukkannya justru membuka celah dobel-tagih bila tipenya berganti.
 */
final class LedgerKey
{
    public static function periode(int $cageId, string $jenisBaris, Carbon|string $periodeAwal): string
    {
        return 'sewa|cage:'.$cageId.'|'.$jenisBaris.'|'.self::tanggal($periodeAwal);
    }

    public static function movement(int $movementId, string $jenisBaris): string
    {
        return 'mv:'.$movementId.'|'.$jenisBaris;
    }

    /** Baris per order (Plug In / Overtime): model = 'inbound'|'outbound'. */
    public static function order(string $model, int $orderId, string $jenisBaris): string
    {
        return 'order:'.$model.':'.$orderId.'|'.$jenisBaris;
    }

    private static function tanggal(Carbon|string $t): string
    {
        return Carbon::parse($t)->toDateString();
    }
}
