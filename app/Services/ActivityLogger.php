<?php

namespace App\Services;

use App\Models\ActivityLog;

/**
 * Satu titik masuk untuk menulis ke `activity_logs` (prd.md §2/§3.1/§7).
 * Jangan `ActivityLog::create()` langsung di controller/page — lewat sini
 * supaya `user_id` selalu terisi otomatis dari sesi yang login dan format
 * `aksi` konsisten (lihat konvensi penamaan di bawah).
 *
 * **Titik yang sudah terhubung** (dicek langsung via `grep ActivityLogger::record`
 * di seluruh `app/`, 2026-09-07 — bukan asumsi): `Penimbangan::create()`
 * ('inbound.buat_cage'), `ScanPutaway::finalizePutaway()` ('putaway.scan'),
 * `PartialPickService` ('outbound.pick'), `GateOutService` ('outbound.gate_out'),
 * `InvoiceGenerationService` ('invoicing.generate'), `CreateInboundOrder`
 * ('inbound.buat_order'), `CreateOutboundOrder` ('outbound.buat_order' --
 * Review 2 Y5, 2026-09-07: pembuatan order sendiri, langkah PALING AWAL
 * di alur masing-masing sisi, sebelumnya tidak pernah tercatat). Kedua
 * sisi (A & B) SUDAH terhubung — catatan lama di komentar ini yang
 * bilang sisi B "belum dihubungkan" sudah tidak akurat, diperbaiki di
 * sini supaya tidak dikutip lagi jadi stale claim di tempat lain (sempat
 * kejadian — lihat RecentActivityWidget).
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
