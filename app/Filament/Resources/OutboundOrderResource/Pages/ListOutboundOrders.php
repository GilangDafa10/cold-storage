<?php

namespace App\Filament\Resources\OutboundOrderResource\Pages;

use App\Filament\Concerns\HasStatusTabs;
use App\Filament\Concerns\OpensRecordDrawers;
use App\Filament\Resources\OutboundOrderResource;
use App\Filament\Support\DrawerEdit;
use App\Models\OutboundOrder;
use App\Services\ActivityLogger;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Alignment;
use Filament\Tables;

class ListOutboundOrders extends ListRecords
{
    use HasStatusTabs;
    use OpensRecordDrawers;

    protected array $extraBodyAttributes = ['class' => 'wms-outbound-screen wms-inbound-screen'];

    protected static string $resource = OutboundOrderResource::class;

    protected static string $view = 'filament.resources.outbound-order-resource.pages.list-outbound-orders';

    public function getSubheading(): string
    {
        return 'Kelola permintaan pengiriman, alokasi cage, dan tindak lanjut pengambilan barang.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('Outbound Order')->icon('heroicon-o-plus')
                ->modalHeading('Outbound Order baru')->modalDescription('Catat pengiriman tanpa meninggalkan daftar.')
                ->modalWidth('2xl')->stickyModalHeader()->stickyModalFooter()
                ->extraModalWindowAttributes(['class' => 'kent-inbound-create-modal kent-outbound-create-modal'])
                ->modalSubmitActionLabel('Simpan outbound')->modalFooterActionsAlignment(Alignment::End)
                ->createAnother(false)->databaseTransaction()
                ->successNotificationTitle('Outbound order berhasil dibuat')
                ->after(fn (OutboundOrder $record) => ActivityLogger::record('outbound.buat_order', 'outbound_orders', $record->id)),
        ];
    }

    protected function configureCreateAction(Actions\CreateAction|Tables\Actions\CreateAction $action): void
    {
        parent::configureCreateAction($action);
        $action->url(null)->slideOver(false);
    }

    protected function configureEditAction(Tables\Actions\EditAction $action): void
    {
        parent::configureEditAction($action);
        DrawerEdit::configure($action, OutboundOrderResource::class);
    }

    public function resetOutboundFilters(): void
    {
        $this->activeTab = 'all';
        $this->tableSearch = '';
        $this->removeTableFilters();
    }

    protected function statusTabOptions(): array
    {
        return ['draft' => 'Draft', 'proses' => 'Proses', 'selesai' => 'Selesai'];
    }
}
