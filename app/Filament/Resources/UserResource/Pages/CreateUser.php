<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Services\UserAccountService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected array $extraBodyAttributes = ['class' => 'wms-master-screen'];

    protected function handleRecordCreation(array $data): Model
    {
        return app(UserAccountService::class)->create($data);
    }

    public function getSubheading(): string
    {
        return 'Tambahkan user dan lengkapi informasi yang diperlukan.';
    }
}
