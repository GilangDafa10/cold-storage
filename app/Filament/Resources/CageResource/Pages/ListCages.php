<?php

namespace App\Filament\Resources\CageResource\Pages;

use App\Filament\Resources\CageResource;
use Filament\Resources\Pages\ListRecords;

class ListCages extends ListRecords
{
    protected array $extraBodyAttributes = ['class' => 'wms-inbound-screen'];

    protected static string $resource = CageResource::class;

    protected static string $view = 'filament.resources.cage-resource.pages.list-cages';
}
