<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Follow-up (2026-09-09, ditemukan saat cek deploy production): 4 file
     * test terpisah (Laporan{Inbound,MovementLog,StockByLocation,Okupansi}Test)
     * semuanya punya pola sama -- jalankan `queue:work --stop-when-empty`
     * SEKALI lalu langsung assert `completed_at` sudah terisi. Export
     * Filament sungguhan sebuah CHAIN multi-tahap (Bus::batch([job per
     * chunk baris]) -> CreateXlsxFile -> ExportCompletion, lihat
     * vendor/filament/actions/src/Concerns/CanExportRecords.php) -- setiap
     * link baru masuk ke tabel `jobs` SETELAH link sebelumnya benar-benar
     * selesai diproses.
     *
     * Ditemukan lewat 3 run GitHub Actions CI berturut-turut hari ini,
     * masing-masing gagal di FILE test export YANG BERBEDA (bukan satu
     * file tertentu yang buggy) dengan pesan identik ("Failed asserting
     * that null is not null" di baris assertNotNull($export->completed_at)).
     * Dicoba reproduksi lokal 10x berturut-turut (5x DB Postgres asli, 5x
     * dipaksa SQLite :memory: PERSIS config CI) -- SELALU lolos, tidak
     * pernah gagal sekali pun. Kesimpulan: bukan bug logika/race di kode
     * export-nya sendiri (kalau iya, harusnya reproducible), tapi runner
     * CI yang lebih lambat/padat (jalan SETELAH 500+ test lain, beban
     * memori/IO terakumulasi) kadang butuh worker `--stop-when-empty`
     * jalan LEBIH dari satu kali sebelum link TERAKHIR chain (yang
     * nge-set completed_at) sempat ter-INSERT ke tabel jobs dan
     * ke-proses.
     *
     * Fix: retry beberapa kali (bukan cuma satu pass) sebelum menyerah --
     * jauh lebih murah & aman daripada percaya satu pass worker SELALU
     * cukup di lingkungan manapun, dan TIDAK menutupi kegagalan
     * sungguhan -- kalau job memang betul-betul gagal (ada baris di
     * `failed_jobs`), `completed_at` tetap tidak akan pernah terisi
     * berapa kali pun diulang, jadi assertion di caller tetap gagal
     * dengan benar pada akhirnya.
     */
    protected function runQueueUntilExportCompletes(int $maxAttempts = 5): ?\stdClass
    {
        $export = null;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $this->artisan('queue:work', [
                '--queue' => 'default',
                '--stop-when-empty' => true,
                '--tries' => 1,
            ])->run();

            $export = \DB::table('exports')->latest('id')->first();

            if ($export && $export->completed_at !== null) {
                break;
            }
        }

        return $export;
    }
}
