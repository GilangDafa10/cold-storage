<?php

namespace App\Filament\Resources\InboundOrderResource\Pages;

use App\Filament\Resources\InboundOrderResource;
use App\Models\InboundOrder;
use App\Services\StockReservationService;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditInboundOrder extends EditRecord
{
    protected array $extraBodyAttributes = ['class' => 'wms-inbound-screen'];

    protected static string $resource = InboundOrderResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(StockReservationService::class)->run($record->customer_id, function () use ($record, $data) {
            $record = InboundOrder::lockForUpdate()->findOrFail($record->id);
            $record->update($data);

            return $record;
        });
    }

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
