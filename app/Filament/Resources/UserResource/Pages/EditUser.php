<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Gate;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected array $extraBodyAttributes = ['class' => 'wms-master-screen'];

    public function getSubheading(): string
    {
        return 'Perbarui informasi user, lalu simpan perubahan.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->authorize(fn (): bool => UserResource::canViewAny())
                ->disabled(fn (): bool => ! UserResource::canDelete($this->record))
                ->tooltip(fn (): ?string => UserResource::canDelete($this->record) ? null : 'Anda tidak memiliki izin menghapus akun ini.')
                ->before(fn () => Gate::authorize('delete', $this->record)),
        ];
    }
}
