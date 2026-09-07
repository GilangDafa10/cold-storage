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
}
