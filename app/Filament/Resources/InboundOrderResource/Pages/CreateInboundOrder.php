<?php

namespace App\Filament\Resources\InboundOrderResource\Pages;

use App\Filament\Resources\InboundOrderResource;
use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;

class CreateInboundOrder extends CreateRecord
{
    protected static string $resource = InboundOrderResource::class;
}
