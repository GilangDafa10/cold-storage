<?php

namespace App\Filament\Resources\PricingTypeResource\Pages;

use App\Filament\Resources\PricingTypeResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePricingType extends CreateRecord
{
    protected static string $resource = PricingTypeResource::class;

    protected array $extraBodyAttributes = ['class' => 'wms-master-screen'];

    public function getSubheading(): string
    {
        return 'Tambahkan jenis tarif dan lengkapi informasi yang diperlukan.';
    }
}
