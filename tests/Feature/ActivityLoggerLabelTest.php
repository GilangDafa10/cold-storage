<?php

namespace Tests\Feature;

use App\Services\ActivityLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Review 3 S4 (2026-09-08): kolom "Aksi" di Log Aktivitas & panel
 * "Aktivitas Terbaru" dulu tampil kode mentah apa adanya. ActivityLogger::label()
 * jadi satu sumber kebenaran label manusiawi -- dipakai LogAktivitas &
 * RecentActivityWidget sekaligus, bukan diformat terpisah di dua tempat
 * yang bisa saling divergen.
 */
class ActivityLoggerLabelTest extends TestCase
{
    /** @return array<string, array{0: string, 1: string}> */
    public static function knownActionCodesProvider(): array
    {
        // Kode-kode ini PERSIS yang benar-benar dipanggil di app
        // (dicek langsung via grep ActivityLogger::record, lihat docblock
        // ActivityLogger) -- kalau ada kode baru ditambah nanti tanpa
        // update label(), fallback default-nya (kode aslinya apa adanya)
        // dijaga test_unknown_code_falls_back_to_raw_code_not_crash di
        // bawah, bukan diam-diam hilang.
        return [
            'user.buat' => ['user.buat', 'Tambah Pengguna'],
            'outbound.hapus_order' => ['outbound.hapus_order', 'Hapus Outbound Order'],
            'outbound.hapus_data_dummy' => ['outbound.hapus_data_dummy', 'Hapus Transaksi Outbound Dummy'],
            'location.demo_density' => ['location.demo_density', 'Siapkan Data Contoh Lokasi'],
            'inbound.buat_order' => ['inbound.buat_order', 'Buat Inbound Order'],
            'inbound.buat_cage' => ['inbound.buat_cage', 'Buat Cage'],
            'putaway.scan' => ['putaway.scan', 'Konfirmasi Peletakan'],
            'outbound.buat_order' => ['outbound.buat_order', 'Buat Outbound Order'],
            'outbound.pick' => ['outbound.pick', 'Konfirmasi Pengambilan'],
            'outbound.override_cage' => ['outbound.override_cage', 'Override Cage Pick List'],
            'outbound.gate_out' => ['outbound.gate_out', 'Konfirmasi Keluar Gudang'],
            'invoicing.generate' => ['invoicing.generate', 'Generate Invoice'],
        ];
    }

    #[DataProvider('knownActionCodesProvider')]
    public function test_known_codes_map_to_human_readable_labels(string $code, string $expectedLabel): void
    {
        $this->assertSame($expectedLabel, ActivityLogger::label($code));
    }

    public function test_unknown_code_falls_back_to_raw_code_not_crash(): void
    {
        $this->assertSame('modul.aksi_baru', ActivityLogger::label('modul.aksi_baru'));
    }
}
