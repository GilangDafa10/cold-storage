<?php

namespace App\Filament\Pages;

use App\Models\OutboundOrder;
use App\Models\Pick;
use Filament\Pages\Page;

class OutboundOverview extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-arrow-up-tray';

    protected static ?string $navigationGroup = 'Outbound';

    protected static ?string $navigationLabel = 'Overview';

    protected static ?int $navigationSort = -1;

    protected static ?string $title = 'Overview Outbound';

    protected static string $view = 'filament.pages.outbound-overview';

    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    public int $outboundOrdersToday;

    public int $picksPending;

    public int $picksCompleted;

    public float $totalNetKgOutToday;

    public function mount(): void
    {
        $today = now()->toDateString();

        $this->outboundOrdersToday = OutboundOrder::whereDate('tanggal', $today)->count();
        $this->picksPending = Pick::whereNull('picked_at')->count();
        $this->picksCompleted = Pick::whereNotNull('picked_at')->count();
        $this->totalNetKgOutToday = (float) Pick::whereDate('picked_at', $today)->sum('net_kg_keluar');
    }
}
