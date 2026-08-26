<?php

namespace App\Filament\Resources\OutboundOrderResource\Pages;

use App\Filament\Resources\OutboundOrderResource;
use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;

class CreateOutboundOrder extends CreateRecord
{
    protected static string $resource = OutboundOrderResource::class;
}
