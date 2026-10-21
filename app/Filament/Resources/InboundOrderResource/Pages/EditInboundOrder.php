<?php

namespace App\Filament\Resources\InboundOrderResource\Pages;

use App\Filament\Resources\InboundOrderResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditInboundOrder extends EditRecord
{
    protected array $extraBodyAttributes = ['class' => 'wms-inbound-screen'];

    protected static string $resource = InboundOrderResource::class;

    public function getSubheading(): string
    {
        return 'Perbarui informasi penerimaan, timbang barang, dan catat isi setiap cage.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
