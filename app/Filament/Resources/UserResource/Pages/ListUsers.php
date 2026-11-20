<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Models\User;
use App\Services\UserAccountService;
use Filament\Actions;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Section;
use Filament\Forms\Form;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    protected array $extraBodyAttributes = ['class' => 'wms-master-screen kent-users-screen'];

    public function getSubheading(): string
    {
        return 'Kelola pengguna, status akun, dan hak akses. Waktu aktivitas ditampilkan dalam WIB.';
    }

    public function form(Form $form): Form
    {
        $form = parent::form($form);

        foreach ($form->getFlatComponents(withHidden: true) as $component) {
            if ($component instanceof Section) {
                $component->heading(null)->description(null);
            }
            if ($component instanceof Field) {
                $component->helperText(null);
                if ($component->getName() === 'username') {
                    $component->label('Username');
                } elseif ($component->getName() === 'email') {
                    $component->label('Email');
                }
            }
        }

        return $form;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('+ User'),
        ];
    }

    protected function configureCreateAction(Actions\CreateAction|Tables\Actions\CreateAction $action): void
    {
        parent::configureCreateAction($action);
        $action->url(null)->modalWidth('2xl')->modalHeading('Tambah User')->stickyModalFooter()
            ->using(fn (array $data): User => app(UserAccountService::class)->create($data));
    }

    protected function configureEditAction(Tables\Actions\EditAction $action): void
    {
        parent::configureEditAction($action);
        $action->url(null)->slideOver(false)
            ->using(fn (User $record, array $data): User => app(UserAccountService::class)->update($record, $data));
    }
}
