<?php

namespace App\Filament\Resources\PalletTypeResource\Pages;

use App\Filament\Resources\PalletTypeResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditPalletType extends EditRecord
{
    protected static string $resource = PalletTypeResource::class;

    protected array $extraBodyAttributes = ['class' => 'wms-master-screen'];

    public function getSubheading(): string
    {
        return 'Perbarui informasi jenis palet, lalu simpan perubahan.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
