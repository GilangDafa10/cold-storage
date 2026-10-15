<?php

namespace App\Filament\Resources\PalletTypeResource\Pages;

use App\Filament\Resources\PalletTypeResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePalletType extends CreateRecord
{
    protected static string $resource = PalletTypeResource::class;

    protected array $extraBodyAttributes = ['class' => 'wms-master-screen'];

    public function getSubheading(): string
    {
        return 'Tambahkan jenis palet dan lengkapi informasi yang diperlukan.';
    }
}
