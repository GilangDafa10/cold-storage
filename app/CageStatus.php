<?php

namespace App;

/**
 * Status lifecycle cage — TETAP, jangan tambah nilai baru tanpa persetujuan
 * (RULES.md §7 / AGENTS-developer-A.md §10): PENDING → STORED → PARTIAL/PICKED → OUT.
 */
enum CageStatus: string
{
    case PENDING = 'PENDING';
    case STORED = 'STORED';
    case PARTIAL = 'PARTIAL';
    case PICKED = 'PICKED';
    case OUT = 'OUT';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Menunggu Peletakan',
            self::STORED => 'Tersimpan',
            self::PARTIAL => 'Sebagian Diambil',
            self::PICKED => 'Sudah Diambil',
            self::OUT => 'Keluar',
        };
    }
}
