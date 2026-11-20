<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Models\User;
use App\Services\UserAccountService;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected array $extraBodyAttributes = ['class' => 'wms-master-screen'];

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(UserAccountService::class)->update($record, $data);
    }

    public function getSubheading(): string
    {
        return 'Perbarui informasi user, lalu simpan perubahan.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->using(fn (User $record): bool => app(UserAccountService::class)->delete($record))
                ->authorize(fn (): bool => UserResource::canViewAny())
                ->disabled(fn (): bool => ! UserResource::canDelete($this->record))
                ->tooltip(fn (): ?string => UserResource::canDelete($this->record) ? null : 'Anda tidak memiliki izin menghapus akun ini.')
                ->before(fn () => Gate::authorize('delete', $this->record)),
        ];
    }
}
