<?php

namespace App\Services;

use App\Models\ActivityLog;

/**
 * Satu titik masuk untuk menulis ke `activity_logs` (prd.md §2/§3.1/§7).
 * Jangan `ActivityLog::create()` langsung di controller/page — lewat sini
 * supaya `user_id` selalu terisi otomatis dari sesi yang login dan format
 * `aksi` konsisten (lihat konvensi penamaan di bawah).
 *
 * **Scope sesi ini**: cuma di-hook ke write-path Developer A (Penimbangan,
 * Scan Putaway) — lihat PROGRESS.md untuk keputusan ini. Write-path
 * Developer B (Scan Pick, Scan Gate-Out, Invoicing) BELUM dihubungkan ke
 * sini, itu perlu ditambahkan Developer B sendiri (atau developer manapun,
 * dengan koordinasi) supaya log aktivitas benar-benar lengkap lintas
 * kedua sisi — cukup panggil `ActivityLogger::record(...)` di titik yang
 * relevan, tidak perlu mengubah service ini.
 *
 * **Konvensi penamaan `aksi`**: `{modul}.{kata_kerja}`, huruf kecil,
 * dipisah titik — mis. `inbound.buat_cage`, `putaway.scan`. Konsisten
 * dengan gaya nama Filament page/route yang sudah dipakai di proyek ini.
 */
class ActivityLogger
{
    public static function record(string $aksi, string $tabel, int $recordId): ActivityLog
    {
        return ActivityLog::create([
            'user_id' => auth()->id(),
            'aksi' => $aksi,
            'tabel' => $tabel,
            'record_id' => $recordId,
            'waktu' => now(),
        ]);
    }
}
