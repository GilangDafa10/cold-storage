<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\HasOperationalDataTable;
use Filament\Pages\Page;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;

class WarehouseStock extends Page implements HasTable
{
    use HasOperationalDataTable, InteractsWithTable {
        HasOperationalDataTable::table insteadof InteractsWithTable;
    }

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationGroup = 'Warehouse';

    protected static ?string $title = 'Stok Aktif';

    protected ?string $subheading = 'Periksa saldo dan reservasi stok per cage.';

    protected static string $dataKind = 'stock';

    protected static string $view = 'filament.pages.warehouse-stock';

    protected array $extraBodyAttributes = ['class' => 'wms-inbound-screen wms-operational-data'];
}
