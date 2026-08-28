<?php

namespace App\Filament\Pages;

use App\CageStatus;
use App\Models\Cage;
use App\Models\InboundOrder;
use Filament\Pages\Page;

class InboundOverview extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-arrow-down-tray';

    protected static ?string $navigationGroup = 'Inbound';

    protected static ?string $navigationLabel = 'Overview';

    protected static ?int $navigationSort = -1;

    protected static ?string $title = 'Overview Inbound';

    protected static string $view = 'filament.pages.inbound-overview';

    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    public int $inboundOrdersToday;

    public int $cagesCreatedToday;

    public int $cagesPendingPutaway;

    public float $totalNetKgToday;

    public function mount(): void
    {
        $today = now()->toDateString();

        $this->inboundOrdersToday = InboundOrder::whereDate('tanggal', $today)->count();
        $this->cagesCreatedToday = Cage::whereDate('tgl_masuk', $today)->count();
        $this->cagesPendingPutaway = Cage::where('status', CageStatus::PENDING)->count();
        $this->totalNetKgToday = (float) Cage::whereDate('tgl_masuk', $today)->sum('net_kg');
    }
}
