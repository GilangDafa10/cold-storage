<?php

namespace App\Filament\Resources\InboundOrderResource\Pages;

use App\Filament\Resources\InboundOrderResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditInboundOrder extends EditRecord
{
    protected array $extraBodyAttributes = ['class' => 'wms-inbound-screen'];

    protected static string $resource = InboundOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
