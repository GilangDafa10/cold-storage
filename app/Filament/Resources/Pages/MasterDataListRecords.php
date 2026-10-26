<?php

namespace App\Filament\Resources\Pages;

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

    protected function configureCreateAction(Actions\CreateAction|Tables\Actions\CreateAction $action): void
    {
        parent::configureCreateAction($action);

        $action->url(null)->slideOver(false)->modalWidth('2xl')->stickyModalHeader()->stickyModalFooter()
            ->extraModalWindowAttributes(['class' => 'kent-master-form'], merge: true);
    }
}
