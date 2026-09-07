<?php

namespace App\Filament\Resources\OutboundOrderResource\Pages;

use App\Filament\Resources\OutboundOrderResource;
use App\Services\ActivityLogger;
use Filament\Resources\Pages\CreateRecord;

class CreateOutboundOrder extends CreateRecord
{
    protected static string $resource = OutboundOrderResource::class;

    /** Review 2 Y5 (2026-09-07): lihat komentar lengkap di CreateInboundOrder. */
    protected function afterCreate(): void
    {
        ActivityLogger::record('outbound.buat_order', 'outbound_orders', $this->record->id);
    }
}
