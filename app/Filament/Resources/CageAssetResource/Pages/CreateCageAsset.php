<?php

namespace App\Filament\Resources\CageAssetResource\Pages;

use App\Filament\Resources\CageAssetResource;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateCageAsset extends CreateRecord
{
    protected static string $resource = CageAssetResource::class;

    protected array $extraBodyAttributes = ['class' => 'wms-master-screen'];

    public function getSubheading(): string
    {
        return 'Tambahkan cage asset dan lengkapi informasi yang diperlukan.';
    }

    protected function getCreatedNotification(): ?Notification
    {
        return CageAssetResource::createdNotification($this->getRecord());
    }

    /**
     * Kent receives a generated identity; customer assets keep their fixed tags.
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return CageAssetResource::prepareNewAssetData($data);
    }
}
