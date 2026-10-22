<?php

namespace App\Filament\Resources\RateCardResource\Pages;

use App\Filament\Concerns\OpensRecordDrawers;
use App\Filament\Resources\RateCardResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListRateCards extends ListRecords
{
    use OpensRecordDrawers;

    protected static string $resource = RateCardResource::class;

    protected static string $view = 'filament.resources.master-data.list-records';

    protected array $extraBodyAttributes = ['class' => 'wms-master-screen'];

    public function getSubheading(): string
    {
        return 'Kelola nominal layanan berdasarkan pelanggan, produk, dan jenis tarif.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('Tambah Tarif'),
        ];
    }
}
