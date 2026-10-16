<?php

namespace App\Filament\Resources\CageResource\Pages;

use App\CageStatus;
use App\Filament\Concerns\HasStatusTabs;
use App\Filament\Resources\CageResource;
use Filament\Resources\Pages\ListRecords;

class ListCages extends ListRecords
{
    use HasStatusTabs;

    protected array $extraBodyAttributes = ['class' => 'wms-inbound-screen'];

    protected static string $resource = CageResource::class;

    protected static string $view = 'filament.resources.cage-resource.pages.list-cages';

    protected function statusTabOptions(): array
    {
        return collect(CageStatus::cases())->mapWithKeys(fn ($status) => [$status->value => $status->label()])->all();
    }
}
