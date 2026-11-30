<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;

class OutboundCepat extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationGroup = 'Outbound';

    protected static ?string $title = 'Outbound Cepat';

    protected ?string $heading = 'Outbound';

    protected static string $view = 'filament.pages.outbound-cepat';

    public static function canAccess(): bool
    {
        return OutboundWork::canAccess();
    }
}
