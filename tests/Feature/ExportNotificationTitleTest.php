<?php

namespace Tests\Feature;

use App\Filament\Exports\CageExporter;
use App\Filament\Exports\InboundOrderExporter;
use App\Filament\Exports\InvoiceExporter;
use App\Filament\Exports\LocationOccupancyExporter;
use App\Filament\Exports\PickExporter;
use App\Filament\Exports\StockMovementExporter;
use Filament\Actions\Exports\Models\Export;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Review 2 Y3 (2026-09-07): "Notifikasi export berbahasa campur" -- judul
 * bahasa Inggris ("Export completed", default vendor
 * Exporter::getCompletedNotificationTitle() yang tidak pernah di-override)
 * sementara isinya sudah lama Indonesia. spec §16 poin 7: bahasa aplikasi
 * Indonesia. Dites sistematis SEMUA 6 exporter yang ada (bukan sample)
 * supaya exporter baru ke depannya juga wajib nurut kalau ditambahkan ke
 * data provider ini.
 */
class ExportNotificationTitleTest extends TestCase
{
    /** @return array<string, array{0: class-string}> */
    public static function exporterProvider(): array
    {
        return [
            'CageExporter' => [CageExporter::class],
            'InboundOrderExporter' => [InboundOrderExporter::class],
            'InvoiceExporter' => [InvoiceExporter::class],
            'LocationOccupancyExporter' => [LocationOccupancyExporter::class],
            'PickExporter' => [PickExporter::class],
            'StockMovementExporter' => [StockMovementExporter::class],
        ];
    }

    #[DataProvider('exporterProvider')]
    public function test_completed_notification_title_is_indonesian_not_default_english(string $exporterClass): void
    {
        $export = new Export;

        $title = $exporterClass::getCompletedNotificationTitle($export);

        $this->assertSame('Export selesai', $title);
        $this->assertNotSame('Export completed', $title);
    }

    /**
     * Review 3 S10 (2026-09-08): "Notifikasi selesai berbunyi '9 baris
     * berhasil diexport' sementara notifikasi awal memakai 'mengekspor'"
     * -- vendor Filament sendiri (notifikasi AWAL, "Mulai mengekspor
     * :count baris...") pakai kata dasar Indonesia baku "ekspor", tapi
     * notifikasi SELESAI (kode kita sendiri, 6 exporter ini) pakai
     * "diexport" (campuran Inggris+imbuhan Indonesia). Dites sistematis
     * semua 6 exporter sekaligus, sama pola dengan test judul di atas.
     */
    #[DataProvider('exporterProvider')]
    public function test_completed_notification_body_uses_indonesian_diekspor_not_mixed_diexport(string $exporterClass): void
    {
        $export = new Export(['successful_rows' => 9, 'total_rows' => 9]);

        $body = $exporterClass::getCompletedNotificationBody($export);

        $this->assertStringContainsString('diekspor', $body);
        $this->assertStringNotContainsString('diexport', $body);
    }
}
