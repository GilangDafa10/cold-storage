<?php

namespace App\Filament\Resources\OutboundOrderResource\Pages;

use App\Filament\Pages\OutboundWork;
use App\Filament\Resources\OutboundOrderResource;
use Filament\Resources\Pages\CreateRecord;

class CreateOutboundOrder extends CreateRecord
{
    protected array $extraBodyAttributes = ['class' => 'wms-outbound-screen'];

    protected static string $resource = OutboundOrderResource::class;

    public function mount(): void
    {
        parent::mount();
        $this->redirect(OutboundWork::getUrl(), navigate: true);
    }

    public function create(bool $another = false): void
    {
        $this->authorizeAccess();
        $this->redirect(OutboundWork::getUrl(), navigate: true);
    }
}
