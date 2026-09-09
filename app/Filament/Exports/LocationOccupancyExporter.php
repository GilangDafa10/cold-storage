<?php

namespace App\Filament\Exports;

use App\Models\Location;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;

/**
 * Laporan Okupansi (prd.md §5.5: "Lokasi terpakai vs kosong") — satu baris
 * per Location. Kolom "Terpakai" pakai definisi kanonik yang sama dengan
 * ScanPutaway/LocationSuggestionService (lihat App\Models\Location::occupyingCages()).
 */
class LocationOccupancyExporter extends Exporter
{
    protected static ?string $model = Location::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('kode')->label('Kode Lokasi'),
            ExportColumn::make('chamber')->label('Chamber'),
            ExportColumn::make('baris')->label('Baris'),
            ExportColumn::make('level')->label('Level'),
            ExportColumn::make('status')->label('Status Lokasi'),
            ExportColumn::make('kapasitas')->label('Kapasitas'),
            ExportColumn::make('occupying_cages_count')->label('Terpakai'),
            ExportColumn::make('kosong')
                ->label('Kosong')
                ->state(fn (Location $record) => max(0, $record->kapasitas - $record->occupying_cages_count)),
            ExportColumn::make('okupansi_persen')
                ->label('Okupansi (%)')
                ->state(fn (Location $record) => $record->kapasitas > 0
                    ? round(($record->occupying_cages_count / $record->kapasitas) * 100)
                    : 0),
        ];
    }

    // Review 2 Y3 (2026-09-07): lihat komentar lengkap di CageExporter.
    public static function getCompletedNotificationTitle(Export $export): string
    {
        return 'Export selesai';
    }

    // Review 3 S10 (2026-09-08): lihat komentar lengkap di CageExporter.
    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = 'Export selesai, '.number_format($export->successful_rows).' '.str('baris')->plural($export->successful_rows).' berhasil diekspor.';

        if ($failedRowsCount = $export->getFailedRowsCount()) {
            $body .= ' '.number_format($failedRowsCount).' '.str('baris')->plural($failedRowsCount).' gagal diekspor.';
        }

        return $body;
    }
}
