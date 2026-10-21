<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Concerns\OpensRecordDrawers;
use App\Filament\Resources\UserResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListUsers extends ListRecords
{
    use OpensRecordDrawers;

    protected static string $resource = UserResource::class;

    protected array $extraBodyAttributes = ['class' => 'wms-master-screen'];

    public function getSubheading(): string
    {
        return 'Kelola pengguna, status akun, dan hak akses. Waktu aktivitas ditampilkan dalam WIB.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('Tambah User'),
        ];
    }
}
