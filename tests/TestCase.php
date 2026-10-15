<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    protected function compiledPanelCss(): string
    {
        $manifestPath = public_path('build/manifest.json');
        $this->assertFileExists($manifestPath, 'Jalankan npm run build sebelum menguji aset panel.');
        $manifest = json_decode(file_get_contents($manifestPath), true, flags: JSON_THROW_ON_ERROR);
        $entry = $manifest['resources/css/wms/admin.css'] ?? null;
        $this->assertNotNull($entry, 'Entry CSS panel belum dibangun. Jalankan npm run build.');
        $path = public_path('build/'.$entry['file']);
        $this->assertFileExists($path);

        return file_get_contents($path);
    }

    /**
     * ExportCompletion menandai export selesai SEBELUM mengantrekan database
     * notification. Jadi completed_at saja bukan tanda seluruh chain selesai.
     * Worker daemon juga dapat berhenti setelah satu job ketika memori full
     * suite melampaui 128 MB. Proses satu job per langkah (tanpa daemon), lalu
     * tunggu antrean test kosong; kegagalan dan batas langkah tetap eksplisit.
     */
    protected function runQueueUntilExportCompletes(int $maxAttempts = 100): ?\stdClass
    {
        $this->assertTrue($this->app->environment('testing'), 'Helper queue hanya untuk lingkungan testing.');
        $this->assertSame('database', config('queue.default'), 'Dispatch export harus memakai database queue pada test ini.');
        $this->assertGreaterThan(0, $maxAttempts);

        $connection = DB::connection(config('queue.connections.database.connection'));
        $jobsTable = config('queue.connections.database.table', 'jobs');
        $queue = config('queue.connections.database.queue', 'default');
        $failedConnection = DB::connection(config('queue.failed.database'));
        $failedTable = config('queue.failed.table', 'failed_jobs');
        $exportId = DB::table('exports')->latest('id')->value('id');
        $this->assertNotNull($exportId, 'Tidak ada export untuk diproses.');
        $export = null;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $this->artisan('queue:work', [
                'connection' => 'database',
                '--queue' => $queue,
                '--once' => true,
                '--sleep' => 0,
                '--tries' => 1,
            ])->assertExitCode(0);

            $failed = $failedConnection->table($failedTable)->get(['id', 'exception']);
            $this->assertCount(0, $failed, 'Queue export gagal: '.$failed->toJson());
            $export = DB::table('exports')->find($exportId);
            $pending = $connection->table($jobsTable)->where('queue', $queue)->count();

            if ($export && $export->completed_at !== null && $pending === 0) {
                $this->assertSame($export->total_rows, $export->successful_rows, 'Ada baris export yang gagal diproses.');

                return $export;
            }
        }

        $remaining = $connection->table($jobsTable)->where('queue', $queue)
            ->get(['id', 'attempts', 'reserved_at', 'available_at', 'payload']);
        $this->fail('Queue export belum selesai setelah '.$maxAttempts.' langkah. Export: '
            .json_encode($export).'; sisa jobs: '.$remaining->toJson());
    }
}
