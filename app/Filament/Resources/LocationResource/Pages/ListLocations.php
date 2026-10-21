<?php

namespace App\Filament\Resources\LocationResource\Pages;

use App\Filament\Concerns\OpensRecordDrawers;
use App\Filament\Resources\LocationResource;
use App\Models\Location;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListLocations extends ListRecords
{
    use OpensRecordDrawers;

    protected static string $resource = LocationResource::class;

    protected static string $view = 'filament.resources.master-data.list-records';

    protected array $extraBodyAttributes = ['class' => 'wms-master-screen'];

    public function getSubheading(): string
    {
        return 'Kelola kamar, baris, kolom, kapasitas tumpukan, dan peta gudang.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('Tambah Lokasi')
                ->mutateFormDataUsing(function (array $data): array {
                    $data['kode'] = Location::composeKode($data['chamber'], $data['baris'], $data['kolom']);
                    $data['baris'] = sprintf('%02d', (int) $data['baris']);

                    return $data;
                }),
        ];
    }
}
