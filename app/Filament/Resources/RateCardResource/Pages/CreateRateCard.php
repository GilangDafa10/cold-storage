<?php

namespace App\Filament\Resources\RateCardResource\Pages;

use App\Filament\Resources\RateCardResource;
use Filament\Resources\Pages\CreateRecord;

class CreateRateCard extends CreateRecord
{
    protected static string $resource = RateCardResource::class;

    protected array $extraBodyAttributes = ['class' => 'wms-master-screen'];

    public function getSubheading(): string
    {
        return 'Tambahkan tarif dan lengkapi informasi yang diperlukan.';
    }
}
