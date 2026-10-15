<?php

namespace App\Filament\Resources\OutboundOrderResource\Pages;

use App\Filament\Pages\PickList;
use App\Filament\Resources\OutboundOrderResource;
use App\Services\OutboundOrderEditService;
use Filament\Actions;
use Filament\Forms\Components\Component;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\View\FilamentView;
use Illuminate\Validation\ValidationException;

class EditOutboundOrder extends EditRecord
{
    protected array $extraBodyAttributes = ['class' => 'wms-outbound-screen'];

    protected static string $resource = OutboundOrderResource::class;

    public function getSubheading(): string
    {
        return 'Periksa detail pengiriman. Pelanggan dan baris SKU terkunci setelah pengambilan dikonfirmasi.';
    }

    public function save(bool $shouldRedirect = true, bool $shouldSendSavedNotification = true): void
    {
        $this->authorizeAccess();
        // Jangan getState()/parent::save(): autosave relasi repeater dapat
        // menghapus pick lewat cascade sebelum guard header dijalankan.
        $this->form->validate();
        try {
            $result = app(OutboundOrderEditService::class)->save($this->getRecord(), (array) $this->form->getRawState());
        } catch (\RuntimeException $error) {
            if ($error->getMessage() !== 'stock-busy') {
                throw $error;
            }
            throw ValidationException::withMessages(['data.lines' => 'Data stok sedang diproses. Coba simpan kembali atau muat ulang halaman.']);
        }
        $this->record = $result['order'];
        $this->fillForm();
        $this->rememberData();
        if ($shouldSendSavedNotification) {
            $this->getSavedNotification()?->send();
        }
        if ($result['regenerate']) {
            Notification::make()->warning()->title('Generate Pick List kembali')
                ->body('Customer atau baris SKU berubah. Pick list pending lama telah dibatalkan; stok fisik tidak berubah.')->persistent()->send();
        }
        if ($shouldRedirect && ($redirectUrl = $this->getRedirectUrl())) {
            $this->redirect($redirectUrl, navigate: FilamentView::hasSpaMode($redirectUrl));
        }
    }

    public function saveFormComponentOnly(Component $component): void
    {
        $this->save(shouldRedirect: false, shouldSendSavedNotification: false);
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('pickList')
                ->label('Buka Pick List')
                ->icon('heroicon-o-clipboard-document-check')
                ->url(fn () => PickList::getUrl(['outboundOrderId' => $this->getRecord()->id])),
            Actions\DeleteAction::make(),
        ];
    }
}
