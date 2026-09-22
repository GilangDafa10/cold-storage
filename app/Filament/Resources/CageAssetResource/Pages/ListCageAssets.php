<?php

namespace App\Filament\Resources\CageAssetResource\Pages;

use App\Filament\Resources\CageAssetResource;
use Filament\Resources\Pages\ListRecords;

class ListCageAssets extends ListRecords
{
    protected static string $resource = CageAssetResource::class;

    protected function getHeaderActions(): array
    {
        // Kosong -- header actions (Generate Massal + Create) sudah
        // didaftarkan langsung di CageAssetResource::table()
        // ->headerActions(), bukan di sini (pola beda dari resource lain
        // supaya "Generate Massal" bisa tampil berdampingan dengan
        // "Create" di toolbar tabel, bukan di atasnya).
        return [];
    }
}
