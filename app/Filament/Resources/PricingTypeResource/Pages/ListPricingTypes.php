<?php

namespace App\Filament\Resources\PricingTypeResource\Pages;

use App\Filament\Concerns\OpensRecordDrawers;
use App\Filament\Resources\PricingTypeResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListPricingTypes extends ListRecords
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
