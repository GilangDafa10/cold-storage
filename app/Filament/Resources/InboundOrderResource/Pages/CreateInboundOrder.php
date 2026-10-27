<?php

namespace App\Filament\Resources\InboundOrderResource\Pages;

use App\Filament\Pages\InboundWork;
use App\Filament\Resources\InboundOrderResource;
use Filament\Resources\Pages\CreateRecord;

class CreateInboundOrder extends CreateRecord
{
    protected array $extraBodyAttributes = ['class' => 'wms-inbound-screen'];

    protected static string $resource = InboundOrderResource::class;

    public function mount(): void
    {
        parent::mount();
        $this->redirect(InboundWork::getUrl(), navigate: true);
    }

    public function create(bool $another = false): void
    {
        $this->authorizeAccess();
        $this->redirect(InboundWork::getUrl(), navigate: true);
    }
}
