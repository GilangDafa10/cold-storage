<?php

namespace App\Filament\Resources\PricingTypeResource\Pages;

use App\Filament\Concerns\OpensRecordDrawers;
use App\Filament\Resources\Pages\MasterDataListRecords;
use App\Filament\Resources\PricingTypeResource;
use Filament\Actions;

class ListPricingTypes extends MasterDataListRecords
{
    use OpensRecordDrawers;

    protected static string $resource = PricingTypeResource::class;

    protected static string $view = 'filament.resources.master-data.list-records';

    protected array $extraBodyAttributes = ['class' => 'wms-master-screen'];

    public function getSubheading(): string
    {
        return 'Kelola jenis layanan, satuan, dan dasar perhitungan tagihan.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('Tambah Jenis Tarif'),
        ];
    }
}
