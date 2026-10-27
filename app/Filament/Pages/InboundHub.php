<?php

namespace App\Filament\Pages;

use App\Filament\Resources\InboundOrderResource;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;

/**
 * Pintu masuk tunggal untuk seluruh area Inbound.
 *
 * Halaman ini sengaja tidak mengambil alih konten atau state dari dua
 * layar operasional. Tugasnya hanya memiliki satu item sidebar bersama,
 * memilih landing page sesuai role, dan menjaga item tersebut tetap aktif
 * pada seluruh route Inbound.
 */
class InboundHub extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-inbox-arrow-down';

    protected static ?string $navigationGroup = 'Inbound';

    protected static ?string $navigationLabel = 'Inbound';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'inbound';

    protected static ?string $title = 'Inbound';

    protected static string $view = 'filament.pages.inbound-hub';

    public static function canAccess(): bool
    {
        $role = auth()->user()?->role;

        return ($role?->canAccessBackOffice() ?? false)
            || ($role?->canScanPutaway() ?? false);
    }

    public static function getNavigationUrl(): string
    {
        if (auth()->user()?->role?->canAccessBackOffice()) {
            return InboundWork::getUrl();
        }

        return ScanPutaway::getUrl();
    }

    /** @return array<NavigationItem> */
    public static function getNavigationItems(): array
    {
        return [
            NavigationItem::make(static::getNavigationLabel())
                ->group(static::getNavigationGroup())
                ->icon(static::getNavigationIcon())
                ->activeIcon(static::getActiveNavigationIcon())
                ->isActiveWhen(fn (): bool => request()->routeIs(
                    static::getRouteName(),
                    InboundOrderResource::getRouteBaseName().'.*',
                    ScanPutaway::getRouteName(),
                    InboundWork::getRouteName(),
                    InboundData::getRouteName(),
                    'filament.admin.resources.cages.*',
                ))
                ->sort(static::getNavigationSort())
                ->url(static::getNavigationUrl()),
        ];
    }

    public function mount(): void
    {
        $this->redirect(static::getNavigationUrl(), navigate: true);
    }
}
