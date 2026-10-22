<?php

namespace App\Filament\Resources\CustomerResource\Pages;

use App\Filament\Concerns\OpensRecordDrawers;
use App\Filament\Resources\CustomerResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListCustomers extends ListRecords
{
    use OpensRecordDrawers;

    protected static string $resource = CustomerResource::class;

    protected static string $view = 'filament.resources.master-data.list-records';

    protected array $extraBodyAttributes = ['class' => 'wms-master-screen'];

    public function getSubheading(): string
    {
        return 'Kelola identitas pelanggan, kontak, dan aturan pengambilan bawaan.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('Tambah Pelanggan'),
        ];
    }
}
