<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected array $extraBodyAttributes = ['class' => 'wms-master-screen'];

    public function getSubheading(): string
    {
        return 'Tambahkan user dan lengkapi informasi yang diperlukan.';
    }
}
