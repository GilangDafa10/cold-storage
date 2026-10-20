<?php

namespace App\Filament\Resources\InboundOrderResource\Pages;

use App\Filament\Resources\InboundOrderResource;
use App\Services\ActivityLogger;
use Filament\Resources\Pages\CreateRecord;

class CreateInboundOrder extends CreateRecord
{
    protected array $extraBodyAttributes = ['class' => 'wms-inbound-screen'];

    protected static string $resource = InboundOrderResource::class;

    public function getSubheading(): string
    {
        return 'Catat pelanggan, jadwal kedatangan, dan dokumen penerimaan barang.';
    }

    /**
     * Review 2 Y5 (2026-09-07): Log Aktivitas dulu cuma catat
     * inbound.buat_cage/putaway.scan/outbound.pick/outbound.gate_out --
     * pembuatan Inbound Order & Outbound Order sendiri (langkah PALING
     * AWAL di alur masing-masing) tidak pernah tercatat sama sekali.
     * spec §2: log "siapa input/scan apa, kapan".
     */
    protected function afterCreate(): void
    {
        ActivityLogger::record('inbound.buat_order', 'inbound_orders', $this->record->id);
    }

    protected function getRedirectUrl(): string
    {
        return InboundOrderResource::getUrl('edit', ['record' => $this->record]);
    }
}
