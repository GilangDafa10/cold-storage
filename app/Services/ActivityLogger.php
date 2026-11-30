<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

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
 * kejadian — lihat RecentActivityWidget). Override Cage Pick List dicatat
 * sebagai `outbound.override_cage`.
 *
 * **Konvensi penamaan `aksi`**: `{modul}.{kata_kerja}`, huruf kecil,
 * dipisah titik — mis. `inbound.buat_cage`, `putaway.scan`. Konsisten
 * dengan gaya nama Filament page/route yang sudah dipakai di proyek ini.
 */
class ActivityLogger
{
    public const QUICK_FIFO_NOTE = 'outbound.cepat_cage_lebih_lama';

    private const PDA_SYNC_CONFLICT = 'pda.sync_conflict';

    public static function record(string $aksi, string $tabel, int $recordId, ?array $metadata = null, bool $system = false): ActivityLog
    {
        $user = $system ? null : auth()->user();
        $metadata = array_merge($metadata ?? [], ['actor' => $user ? [
            'type' => 'user', 'id' => $user->id, 'name' => $user->name, 'role' => $user->role?->value,
        ] : ['type' => 'system']]);

        return ActivityLog::create([
            'user_id' => $user?->id,
            'aksi' => $aksi,
            'tabel' => $tabel,
            'record_id' => $recordId,
            'waktu' => now(),
            'metadata' => $metadata,
        ]);
    }

    public static function recordPdaSyncConflict(User $operator, string $table, int $recordId, array $metadata): void
    {
        DB::transaction(function () use ($operator, $table, $recordId, $metadata): void {
            // Serialize retries, including back-office sessions without a PDA binding.
            User::lockForUpdate()->findOrFail($operator->id);
            $logged = ActivityLog::where('aksi', self::PDA_SYNC_CONFLICT)->where('user_id', $operator->id)
                ->where('tabel', $table)->where('record_id', $recordId)->where('metadata->event_id', $metadata['event_id'])->exists();
            if (! $logged) {
                self::record(self::PDA_SYNC_CONFLICT, $table, $recordId, array_filter($metadata, fn ($value) => $value !== null));
            }
        }, 3);
    }

    /**
     * Review 3 S4 (2026-09-08): kolom "Aksi" di Log Aktivitas & panel
     * "Aktivitas Terbaru" (Home) dulu tampil kode mentah apa adanya
     * (`inbound.buat_order`, `putaway.scan`, dst) -- kelas masalah yang
     * sama dengan B9 yang sudah lebih dulu diperbaiki di tempat lain
     * (status enum InboundOrder/OutboundOrder, format*Label() masing-
     * masing), tinggal diterapkan di sini. Daftar di bawah memuat kode
     * yang benar-benar dipakai (lihat docblock class ini di atas untuk
     * daftar lengkap & titik pemanggilannya) -- default fallback tetap
     * menampilkan kode aslinya apa adanya kalau ada kode baru yang belum
     * terdaftar di sini (bukan crash/kosong), supaya tidak ada yang tiba-
     * tiba hilang dari log kalau ada modul baru nambah aksi baru tanpa
     * update method ini.
     */
    public static function label(string $aksi): string
    {
        return match ($aksi) {
            'pda.device_expired' => 'Lepaskan Kunci PDA karena Tidak Aktif',
            self::PDA_SYNC_CONFLICT => 'Rekonsiliasi PDA',
            'pda.device_bound' => 'Hubungkan PDA Aktif Operator',
            'pda.device_released' => 'Lepaskan PDA Aktif Operator',
            'sundries.add' => 'Tambah Sundries pada Order',
            'sundries.cancel' => 'Batalkan Sundries pada Order',
            'customer.speed_suggested' => 'Hitung Saran Kecepatan Keluar Pelanggan',
            'customer.speed_reviewed' => 'Tinjau Saran Kecepatan Keluar Pelanggan',
            'pallet_type.buat_batch' => 'Siapkan Jenis Cage per Batch',
            'cage_asset.tare' => 'Ubah Tare Individual Cage / Palet',
            'cage_asset.owner' => 'Ubah Pemilik Cage / Palet',
            'inbound.palet_tanpa_tag' => 'Buat Nomor Palet Tanpa Tag',
            'user.buat' => 'Tambah Pengguna',
            'user.update' => 'Ubah Pengguna',
            'user.delete' => 'Hapus Pengguna',
            'outbound.hapus_order' => 'Hapus Outbound Order',
            'outbound.hapus_data_dummy' => 'Hapus Transaksi Outbound Dummy',
            'location.demo_density' => 'Siapkan Data Contoh Lokasi',
            'user.master_permission' => 'Ubah Izin Tambah Pelanggan / SKU',
            'inbound.buat_order' => 'Buat Inbound Order',
            'inbound.ubah_tare' => 'Ubah Tare Penerimaan',
            'inbound.selisih_berat' => 'Konfirmasi Selisih Berat Inbound',
            'inbound.sku_sementara' => 'Buat SKU Sementara',
            'inbound.lengkapi_sku' => 'Lengkapi SKU Cage',
            'outbound.timbang_admin' => 'Timbang Sisa Cage di Admin',
            'outbound.muat_admin' => 'Konfirmasi Muat oleh Admin',
            'outbound.kembali_kamar' => 'Siapkan Pengembalian Sisa Cage',
            'inbound.buat_cage' => 'Buat Cage',
            'inbound.tujuan' => 'Tetapkan Lokasi Tujuan Inbound',
            'inbound.storage_plan' => 'Ubah Perkiraan Cage dan Pilihan Lantai/Rak',
            'inbound.perjanjian_bm' => 'Ubah Perjanjian Bongkar Muat',
            'customer.outbound_speed' => 'Ubah Kelas Kecepatan Keluar Pelanggan',
            'cage.update' => 'Ubah Cage',
            'cage.delete' => 'Hapus Cage',
            'putaway.pda_claim' => 'Menyiapkan tugas peletakan di PDA',
            'putaway.pda_cancel' => 'Membatalkan persiapan peletakan di PDA',
            'putaway.pda_sync' => 'Menyinkronkan hasil peletakan PDA',
            'putaway.scan' => 'Konfirmasi Peletakan',
            'outbound.alokasi_otomatis' => 'Alokasi Outbound Otomatis',
            'outbound.loading_dock' => 'Finalisasi Keluar Loading Dock',
            'outbound.buat_order' => 'Buat Outbound Order',
            self::QUICK_FIFO_NOTE => 'Outbound Cepat · Ada Cage Lebih Lama',
            'outbound.koreksi_status' => 'Koreksi Status Outbound',
            'outbound.siap_dock' => 'Siapkan Cage dari Kamar ke Dock',
            'putaway.release' => 'Lepaskan Kunci Peletakan',
            'outbound.pick' => 'Konfirmasi Pengambilan',
            'outbound.pda_claim' => 'Siapkan Tugas di PDA',
            'outbound.pda_release' => 'Lepaskan Kunci Tugas PDA',
            'outbound.pda_issue' => 'Laporan Kendala PDA',
            'outbound.pda_issue_resolved' => 'Penanganan Kendala PDA',
            'outbound.override_cage' => 'Override Cage Pick List',
            'outbound.gate_out' => 'Konfirmasi Keluar Gudang',
            'outbound.gate_out_late' => 'Catat Waktu Keluar Sebenarnya',
            'invoicing.review_exit' => 'Tinjau Tagihan Setelah Koreksi Keluar',
            'location.move' => 'Pindah Lokasi Cage',
            'pda.pin_initialized' => 'Inisialisasi PIN PDA',
            'order.date_correction' => 'Koreksi Tanggal Order',
            'location.settings' => 'Ubah Pengaturan Lokasi',
            'location.map' => 'Petakan Lokasi Lantai',
            'location.delete' => 'Hapus Lokasi',
            'invoicing.generate' => 'Generate Invoice',
            'invoicing.hitung_ppn' => 'Hitung Ulang PPN Invoice',
            'invoicing.ubah_status' => 'Ubah Status Invoice',
            'maintenance.reconcile_inbound' => 'Rekonsiliasi Status Inbound Lama',
            'maintenance.reconcile_fifo' => 'Rekonstruksi Kelompok FIFO Lama',
            'maintenance.reconcile_code' => 'Rekonstruksi Code Cage Lama',
            'maintenance.sample_labels.v1' => 'Perbarui Keterangan Data',
            default => $aksi,
        };
    }
}
