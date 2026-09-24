<?php

namespace App\Filament\Imports;

use App\Models\Location;
use Filament\Actions\Imports\ImportColumn;
use Filament\Actions\Imports\Importer;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Validation\ValidationException;

class LocationImporter extends Importer
{
    protected static ?string $model = Location::class;

    public static function getColumns(): array
    {
        return [
            // Revisi P2-5: kode opsional -- kalau kosong disusun dari kamar
            // (chamber) + level ("4K-L1"). Kode BARU wajib berformat
            // <kamar>-L<level>; kode lokasi LAMA (mis. "A-01-1") tetap
            // boleh di-update lewat upsert (rak fisiknya sudah terpasang).
            ImportColumn::make('kode')
                ->label('Kode Lokasi')
                ->rules(['nullable', 'max:255']),
            ImportColumn::make('chamber')
                ->requiredMapping()
                ->rules(['required', 'max:255']),
            ImportColumn::make('baris')
                ->rules(['max:255']),
            ImportColumn::make('level')
                ->rules(['max:255']),
            // Revisi A2 (K1): kosong = tidak dibatasi (lokasi baru). Untuk baris
            // yang SUDAH ada, sel kosong tidak menimpa kapasitas yang ada.
            ImportColumn::make('kapasitas')
                ->numeric()
                ->ignoreBlankState()
                ->rules(['nullable', 'integer', 'min:1']),
            // Review #1 D-6: nilai kolom di-rename aktif/nonaktif -> normal/blocked.
            ImportColumn::make('status')
                ->rules(['in:normal,blocked']),
        ];
    }

    public function resolveRecord(): ?Location
    {
        // Upsert by kode — supaya re-upload CSV yang sama meng-update lokasi
        // existing, bukan bikin duplikat (kode wajib unik).
        if (blank($this->data['kode'] ?? null) && filled($this->data['chamber'] ?? null) && filled($this->data['level'] ?? null)) {
            $this->data['kode'] = Location::composeKode($this->data['chamber'], $this->data['level']);
        }

        $kode = $this->data['kode'] ?? null;

        if (filled($kode) && ! preg_match(Location::KODE_PATTERN, $kode) && ! Location::where('kode', $kode)->exists()) {
            throw ValidationException::withMessages([
                'kode' => 'Kode lokasi baru harus berformat <kamar>-L<level>, contoh 4K-L1.',
            ]);
        }

        return Location::firstOrNew([
            'kode' => $this->data['kode'] ?? null,
        ]);
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        $body = 'Import lokasi selesai, '.number_format($import->successful_rows).' '.str('baris')->plural($import->successful_rows).' berhasil diimport.';

        if ($failedRowsCount = $import->getFailedRowsCount()) {
            $body .= ' '.number_format($failedRowsCount).' '.str('baris')->plural($failedRowsCount).' gagal diimport.';
        }

        return $body;
    }
}
