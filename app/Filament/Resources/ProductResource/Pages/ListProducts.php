<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Concerns\OpensRecordDrawers;
use App\Filament\Resources\Pages\MasterDataListRecords;
use App\Filament\Resources\ProductResource;
use Filament\Actions;

class ListProducts extends MasterDataListRecords
{
    use OpensRecordDrawers;

    protected static string $resource = ProductResource::class;

    protected static string $view = 'filament.resources.master-data.list-records';

    protected array $extraBodyAttributes = ['class' => 'wms-master-screen'];

    public function getSubheading(): string
    {
        return 'Kelola SKU, satuan, berat per dus, dan aturan pengambilan produk.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('Tambah Produk'),
        ];
    }
}
