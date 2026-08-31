<?php

namespace App\Filament\Imports;

use App\Models\Location;
use Filament\Actions\Imports\ImportColumn;
use Filament\Actions\Imports\Importer;
use Filament\Actions\Imports\Models\Import;

class LocationImporter extends Importer
{
    protected static ?string $model = Location::class;

    public static function getColumns(): array
    {
        return [
            ImportColumn::make('kode')
                ->label('Kode Lokasi')
                ->requiredMapping()
                ->rules(['required', 'max:255']),
            ImportColumn::make('chamber')
                ->requiredMapping()
                ->rules(['required', 'max:255']),
            ImportColumn::make('baris')
                ->rules(['max:255']),
            ImportColumn::make('level')
                ->rules(['max:255']),
            ImportColumn::make('kapasitas')
                ->numeric()
                ->rules(['integer', 'min:1']),
            // Review #1 D-6: nilai kolom di-rename aktif/nonaktif -> normal/blocked.
            ImportColumn::make('status')
                ->rules(['in:normal,blocked']),
        ];
    }

    public function resolveRecord(): ?Location
    {
        // Upsert by kode — supaya re-upload CSV yang sama meng-update lokasi
        // existing, bukan bikin duplikat (kode wajib unik).
        return Location::firstOrNew([
            'kode' => $this->data['kode'],
        ]);
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        $body = 'Import lokasi selesai, ' . number_format($import->successful_rows) . ' ' . str('baris')->plural($import->successful_rows) . ' berhasil diimport.';

        if ($failedRowsCount = $import->getFailedRowsCount()) {
            $body .= ' ' . number_format($failedRowsCount) . ' ' . str('baris')->plural($failedRowsCount) . ' gagal diimport.';
        }

        return $body;
    }
}
