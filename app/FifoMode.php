<?php

namespace App;

/**
 * Revisi lanjutan #4 (2026-09-23, acceptance checklist §18): urutan pick
 * otomatis per customer -- FIFO (tanggal masuk, default & perilaku lama)
 * atau FEFO (expiry terdekat). Ini SEPENUHNYA soal urutan pilih cage,
 * bukan mengubah aturan lain (cage PARTIAL tetap didahulukan di kedua
 * mode, cage expired tetap dikecualikan dari auto-pick di kedua mode --
 * lihat FifoService::availableCagesFifoOrder()).
 */
enum FifoMode: string
{
    case FIFO = 'fifo';
    case FEFO = 'fefo';

    public function label(): string
    {
        return match ($this) {
            self::FIFO => 'FIFO (tanggal masuk)',
            self::FEFO => 'FEFO (expiry terdekat)',
        };
    }
}
