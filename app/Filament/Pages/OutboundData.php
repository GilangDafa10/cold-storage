<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\HasOperationalDataTable;
use Filament\Pages\Page;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;

class OutboundData extends Page implements HasTable
{
    use HasOperationalDataTable, InteractsWithTable {
        HasOperationalDataTable::table insteadof InteractsWithTable;
    }

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationGroup = 'Outbound';

    protected static ?string $title = 'Data Outbound';

    protected static string $dataKind = 'outbound';

    protected static string $view = 'filament.pages.outbound-data';

    protected array $extraBodyAttributes = ['class' => 'wms-inbound-screen wms-operational-data'];

    public function getTableColumnToggleFormStateSessionKey(): string
    {
        return 'tables.outbound_data_full_columns';
    }
}
