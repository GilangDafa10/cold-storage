<?php

namespace App\Filament\Imports;

use App\CageAssetKondisi;
use App\Models\CageAsset;
use App\Models\PalletType;
use App\Services\CageAssetIdGenerator;
use Filament\Actions\Imports\ImportColumn;
use Filament\Actions\Imports\Importer;
use Filament\Actions\Imports\Models\Import;

/**
 * Revisi P0 Item 1 §10 (2026-09-23, disetujui user): migrasi/mapping nomor
 * cage fisik LAMA (Excel, mis. 001-019) ke Cage Asset baru. Prinsip yang
 * sama seperti Generate Massal/CreateCageAsset tetap berlaku di sini:
 * `kode`/`barcode` SELALU digenerate sistem, TIDAK PERNAH datang dari CSV
 * -- CSV cuma menyuplai `nomor_lama` (untuk traceability) + nama jenis
 * palet (dicocokkan ke Master Jenis Palet yang sudah ada).
 *
 * Upsert by `nomor_lama` (keputusan user): re-upload CSV yang sama (mis.
 * abis perbaiki typo di baris lain) tidak bikin Cage Asset duplikat untuk
 * nomor lama yang sama. Untuk baris yang SUDAH pernah diimport
 * sebelumnya, jenis palet & kode/barcode-nya TIDAK disentuh lagi (lihat
 * beforeSave()) -- kode sudah permanen mengikuti letter_prefix jenis
 * palet SAAT PERTAMA KALI dibuat, mengubah jenis palet belakangan lewat
 * CSV berisiko bikin kode & jenis palet tidak nyambung lagi (mis. kode
 * "A-0003" tapi jenis palet-nya jadi "B"). Koreksi jenis palet untuk aset
 * yang sudah ada tetap lewat form Edit biasa (pallet_type_id di sana pun
 * ->disabledOn('edit'), jadi memang sengaja tidak bisa diubah sama sekali
 * setelah aset dibuat -- konsisten).
 */
class CageAssetImporter extends Importer
{
    protected static ?string $model = CageAsset::class;

    public static function getColumns(): array
    {
        return [
            ImportColumn::make('nomor_lama')
                ->label('Nomor Lama')
                ->requiredMapping()
                ->rules(['required', 'max:255']),
            ImportColumn::make('jenis_palet')
                ->label('Jenis Palet')
                ->requiredMapping()
                // ->relationship() di sini murni dipakai untuk validasi
                // otomatis Filament ("jenis palet tidak ditemukan") --
                // pengisian pallet_type_id yang sesungguhnya dikontrol
                // manual lewat fillRecordUsing() di bawah supaya bisa
                // dilewati untuk baris yang sudah ada (lihat komentar
                // class).
                ->relationship(name: 'palletType', resolveUsing: 'nama')
                ->rules(['required'])
                ->fillRecordUsing(function (CageAsset $record, string $state) {
                    if ($record->exists) {
                        return;
                    }

                    $record->pallet_type_id = PalletType::where('nama', $state)->value('id');
                }),
            // Revisi A3: kondisi opsional (Baik/Rusak/Perbaikan). Kosong = Baik
            // untuk aset baru; untuk aset yang SUDAH ada, sel kosong tidak
            // mengubah kondisinya, sel berisi memperbaruinya (jalan cepat
            // menandai banyak cage rusak).
            ImportColumn::make('kondisi')
                ->label('Kondisi')
                ->ignoreBlankState()
                ->rules(['nullable', 'in:baik,rusak,perbaikan,Baik,Rusak,Perbaikan,BAIK,RUSAK,PERBAIKAN'])
                ->fillRecordUsing(function (CageAsset $record, ?string $state) {
                    if (filled($state)) {
                        $record->kondisi = CageAssetKondisi::from(mb_strtolower(trim($state)));
                    }
                }),
        ];
    }

    public function resolveRecord(): ?CageAsset
    {
        return CageAsset::firstOrNew([
            'nomor_lama' => $this->data['nomor_lama'],
        ]);
    }

    /**
     * Kode & barcode digenerate di sini (SEKALI, saat baris ini benar-benar
     * baru) -- bukan di kolom manapun, konsisten dengan CreateCageAsset.
     */
    public function beforeSave(): void
    {
        if ($this->record->exists) {
            return;
        }

        $palletType = PalletType::findOrFail($this->record->pallet_type_id);
        $kode = app(CageAssetIdGenerator::class)->generate($palletType);

        $this->record->kode = $kode;
        $this->record->barcode = $kode;
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        $body = 'Import Cage Asset selesai, '.number_format($import->successful_rows).' '.str('baris')->plural($import->successful_rows).' berhasil diimport.';

        if ($failedRowsCount = $import->getFailedRowsCount()) {
            $body .= ' '.number_format($failedRowsCount).' '.str('baris')->plural($failedRowsCount).' gagal diimport.';
        }

        return $body;
    }
}
