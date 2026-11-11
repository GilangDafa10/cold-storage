<?php

namespace App;

/** Mode pengelompokan stok untuk rekomendasi pengambilan otomatis. */
enum FifoMode: string
{
    case STRICT = 'strict';
    case ARRIVAL_WINDOW = 'arrival_window';
    case INBOUND_ORDER = 'inbound_order';
    case CALENDAR_WEEK = 'calendar_week';
    case CALENDAR_MONTH = 'calendar_month';
    case FEFO = 'fefo';

    public function label(): string
    {
        return match ($this) {
            self::STRICT => 'Ketat — Tanggal Masuk',
            self::ARRIVAL_WINDOW => 'Kelompok Kedatangan — Toleransi Hari',
            self::INBOUND_ORDER => 'Per Inbound Order',
            self::CALENDAR_WEEK => 'Per Minggu Kalender',
            self::CALENDAR_MONTH => 'Per Bulan Kalender',
            self::FEFO => 'FEFO — Expiry Terdekat',
        };
    }
}
