<?php

namespace App\Filament\Resources\PricingTypeResource\Pages;

use App\Filament\Resources\PricingTypeResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditPricingType extends EditRecord
{
    protected static string $resource = PricingTypeResource::class;

    protected array $extraBodyAttributes = ['class' => 'wms-master-screen'];

    public function getSubheading(): string
    {
        return 'Perbarui informasi jenis tarif, lalu simpan perubahan.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
