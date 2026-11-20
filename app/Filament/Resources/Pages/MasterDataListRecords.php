<?php

namespace App\Filament\Resources\Pages;

use App\Filament\Support\DrawerEdit;
use App\Filament\Support\MasterDataForm;
use Filament\Actions;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

abstract class MasterDataListRecords extends ListRecords
{
    public function form(Form $form): Form
    {
        return MasterDataForm::configure(parent::form($form));
    }

    protected function configureTableAction(Tables\Actions\Action $action): void
    {
        parent::configureTableAction($action);

        $style = match (true) {
            $action instanceof Tables\Actions\EditAction => ['edit', 'heroicon-o-pencil-square', 'Edit'],
            $action instanceof Tables\Actions\DeleteAction => ['delete', 'heroicon-o-trash', 'Hapus'],
            $action->getName() === 'cetakLabel' => ['print', 'heroicon-o-printer', 'Cetak Label'],
            $action->getName() === 'mapCoordinates' => ['map', 'heroicon-o-map-pin', 'Petakan Lokasi Lama'],
            default => null,
        };

        if ($style) {
            [$name, $icon, $label] = $style;
            $action->iconButton()->icon($icon)->label($label)->tooltip($label)
                ->extraAttributes(['class' => 'kent-master-action kent-master-action--'.$name], merge: true);
        }
    }

    protected function configureEditAction(Tables\Actions\EditAction $action): void
    {
        parent::configureEditAction($action);

        $resource = static::getResource();
        DrawerEdit::configure($action, $resource)->slideOver(false)
            ->form(function (Form $form) use ($resource): Form {
                $form = MasterDataForm::configure($resource::form($form));

                return $form->schema([...$form->getComponents(), Hidden::make('_master_revision')->required()]);
            })
            ->mutateRecordDataUsing(fn (array $data, Model $record): array => $data + ['_master_revision' => $this->masterRevision($record)])
            ->beforeFormValidated(function (Model $record, $livewire) use ($resource): void {
                abort_unless($resource::canEdit($record), 403);
                $form = $livewire->getMountedTableActionForm();
                $revision = (array) $form->getRawState();
                $current = $record->newQuery()->lockForUpdate()->find($record->getKey());
                if (! $current || ! hash_equals($this->masterRevision($current), (string) ($revision['_master_revision'] ?? ''))) {
                    Notification::make()->warning()->title('Data sudah diperbarui')
                        ->body('Operator lain telah mengubah atau menghapus data ini. Salin isian Anda, lalu tutup dan buka kembali formulir untuk memakai data terbaru.')->persistent()->send();
                    throw ValidationException::withMessages([$form->getStatePath().'._master_revision' => 'Buka kembali formulir sebelum menyimpan.']);
                }
                $record->setRawAttributes($current->getAttributes(), true);
            })
            ->using(function (Model $record, array $data, $livewire) use ($resource): Model {
                abort_unless($resource::canEdit($record), 403);
                unset($data['_master_revision']);
                try {
                    $record->update($data);
                } catch (ValidationException $error) {
                    $path = $livewire->getMountedTableActionForm()->getStatePath();
                    throw ValidationException::withMessages(collect($error->errors())
                        ->mapWithKeys(fn ($messages, $key) => [$path.'.'.$key => $messages])->all());
                }

                return $record;
            });
    }

    private function masterRevision(Model $record): string
    {
        $attributes = array_intersect_key($record->getRawOriginal(), array_flip([
            $record->getKeyName(), 'created_at', 'updated_at', ...$record->getFillable(),
        ]));
        ksort($attributes);

        return hash_hmac('sha256', $record->getTable().':'.$record->getKey().':'.json_encode($attributes), (string) config('app.key'));
    }

    protected function configureCreateAction(Actions\CreateAction|Tables\Actions\CreateAction $action): void
    {
        parent::configureCreateAction($action);

        $action->url(null)->slideOver(false)->modalWidth('2xl')->stickyModalHeader()->stickyModalFooter()
            ->extraModalWindowAttributes(['class' => 'kent-master-form'], merge: true);
    }
}
