<?php

namespace App\Filament\Resources\PalletTypeResource\Pages;

use App\Filament\Concerns\OpensRecordDrawers;
use App\Filament\Resources\Pages\MasterDataListRecords;
use App\Filament\Resources\PalletTypeResource;
use Filament\Actions;

class ListPalletTypes extends MasterDataListRecords
{
    use OpensRecordDrawers;

    protected static string $resource = PalletTypeResource::class;

    protected static string $view = 'filament.resources.master-data.list-records';

    protected array $extraBodyAttributes = ['class' => 'wms-master-screen'];

    public function getSubheading(): string
    {
        return 'Kelola jenis palet, berat tare, dan awalan kode cage fisik.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('Tambah Jenis Palet'),
        ];
    }
}
