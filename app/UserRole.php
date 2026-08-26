<?php

namespace App;

/**
 * Empat role per prd.md §4 — jangan tambah nilai baru tanpa persetujuan.
 * Enforcement per-screen (middleware/policy) belum dibangun, lihat
 * PROGRESS.md Fase 0; enum ini baru dipakai Master User untuk assign role.
 */
enum UserRole: string
{
    case ADMIN = 'admin';
    case SUPERVISOR = 'supervisor';
    case FORKLIFT_DRIVER = 'forklift_driver';
    case GATE_SECURITY = 'gate_security';

    public function label(): string
    {
        return match ($this) {
            self::ADMIN => 'Admin',
            self::SUPERVISOR => 'Supervisor / Owner',
            self::FORKLIFT_DRIVER => 'Forklift Driver',
            self::GATE_SECURITY => 'Gate / Security',
        };
    }
}
