<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\HasOperationalDataTable;
use Filament\Pages\Page;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;

class InboundData extends Page implements HasTable
{
    use HasOperationalDataTable, InteractsWithTable {
        HasOperationalDataTable::table insteadof InteractsWithTable;
    }

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationGroup = 'Inbound';

    protected static ?string $title = 'Data Inbound';

    protected static string $dataKind = 'inbound';

    protected static string $view = 'filament.pages.inbound-data';

    protected array $extraBodyAttributes = ['class' => 'wms-inbound-screen wms-operational-data'];

    public function getTableColumnToggleFormStateSessionKey(): string
    {
        // Start the full-column layout without inheriting hidden detail columns.
        return 'tables.inbound_data_full_columns';
    }
}
