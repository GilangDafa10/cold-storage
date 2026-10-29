<?php

namespace App\Filament\Resources\Pages;

use App\Filament\Support\DrawerEdit;
use App\Filament\Support\MasterDataForm;
use Filament\Actions;
use Filament\Forms\Form;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables;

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

        DrawerEdit::configure($action, static::getResource())->slideOver(false);
    }

    protected function configureCreateAction(Actions\CreateAction|Tables\Actions\CreateAction $action): void
    {
        parent::configureCreateAction($action);

        $action->url(null)->slideOver(false)->modalWidth('2xl')->stickyModalHeader()->stickyModalFooter()
            ->extraModalWindowAttributes(['class' => 'kent-master-form'], merge: true);
    }
}
