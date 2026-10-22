<?php

namespace App\Filament\Resources\Pages;

use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables;

abstract class MasterDataListRecords extends ListRecords
{
    protected function configureCreateAction(Actions\CreateAction|Tables\Actions\CreateAction $action): void
    {
        parent::configureCreateAction($action);

        $action->url(null)->slideOver(false)->modalWidth('2xl')->stickyModalHeader()->stickyModalFooter();
    }
}
