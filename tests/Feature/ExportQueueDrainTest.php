<?php

namespace Tests\Feature;

use App\Filament\Exports\CageExporter;
use App\Models\User;
use Filament\Actions\Exports\Jobs\ExportCompletion;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\AssertionFailedError;
use Tests\Fixtures\FailingExportNotification;
use Tests\TestCase;

class ExportQueueDrainTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['queue.default' => 'database']);
    }

    private function export(): Export
    {
        return Export::create([
            'file_disk' => 'local', 'file_name' => 'queue-drain', 'exporter' => CageExporter::class,
            'total_rows' => 1, 'successful_rows' => 1, 'user_id' => User::factory()->admin()->create()->id,
        ]);
    }

    public function test_helper_drains_notification_queued_after_export_completion(): void
    {
        $export = $this->export();
        ExportCompletion::dispatch($export, []);

        $result = $this->runQueueUntilExportCompletes();

        $this->assertNotNull($result->completed_at);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $export->user_id]);
    }

    public function test_completed_export_with_pending_notification_is_not_treated_as_drained(): void
    {
        $export = $this->export();
        ExportCompletion::dispatch($export, []);
        // Simulasi worker yang berhenti setelah satu job, termasuk karena
        // memori daemon: completed_at terisi, tetapi notifikasi masih di jobs.
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--sleep' => 0])->assertExitCode(0);
        $this->assertNotNull($export->fresh()->completed_at);
        $this->assertContains(SendQueuedNotifications::class, DB::table('jobs')->pluck('payload')
            ->map(fn ($payload) => json_decode($payload, true)['data']['commandName'])->all());
        $this->assertDatabaseCount('notifications', 0);

        $this->runQueueUntilExportCompletes();

        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $export->user_id]);
    }

    public function test_helper_rejects_failed_notification_even_when_export_is_completed(): void
    {
        $export = $this->export();
        $export->update(['completed_at' => now()]);
        $export->user->notify(new FailingExportNotification([]));

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('Queue export gagal');

        $this->runQueueUntilExportCompletes();
    }

    public function test_helper_reports_pending_jobs_when_attempt_budget_is_exhausted(): void
    {
        ExportCompletion::dispatch($this->export(), []);

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('Queue export belum selesai setelah 1 langkah');

        $this->runQueueUntilExportCompletes(maxAttempts: 1);
    }
}
