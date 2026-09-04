<?php

namespace App\Filament\Pages;

use App\DashboardPeriod;
use App\Filament\Resources\OutboundOrderResource;
use App\Filament\Widgets\OutboundOverviewStatsWidget;
use App\Filament\Widgets\OutboundTrendChartWidget;
use App\Models\OutboundOrder;
use Filament\Actions\Action;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Form;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Pages\Page;
use Illuminate\Support\Collection;

class OutboundOverview extends Page
{
    use HasFiltersForm;

    protected static ?string $navigationIcon = 'heroicon-o-arrow-up-tray';

    protected static ?string $navigationGroup = 'Outbound';

    protected static ?string $navigationLabel = 'Overview';

    protected static ?int $navigationSort = -2;

    protected static ?string $title = 'Overview Outbound';

    protected static string $view = 'filament.pages.outbound-overview';

    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    // UI redesign Fase 3 (2026-09-02): 4 kartu angka pindah ke
    // OutboundOverviewStatsWidget -- lihat catatan sama di
    // InboundOverview.php.
    /** @var Collection<int, OutboundOrder> */
    public Collection $openOrders;

    public function mount(): void
    {
        // UI redesign Fase 3: insight "Outbound Order Masih Berjalan" --
        // draft/proses (belum selesai), diurutkan yang paling lama
        // duluan (order yang "nyangkut" paling lama paling perlu
        // perhatian).
        $this->openOrders = OutboundOrder::query()
            ->whereIn('status', ['draft', 'proses'])
            ->with('customer')
            ->orderBy('tanggal')
            ->limit(5)
            ->get();
    }

    protected function getHeaderWidgets(): array
    {
        return [OutboundOverviewStatsWidget::class, OutboundTrendChartWidget::class];
    }

    public function getSubheading(): string
    {
        return 'Ringkasan pick & outbound — '.$this->period()->rangeLabel().'.';
    }

    protected function period(): DashboardPeriod
    {
        return DashboardPeriod::fromFilter($this->filters['period'] ?? null);
    }

    /** Sama pola dengan InboundOverview::filtersForm() -- lihat komentar di sana. */
    public function filtersForm(Form $form): Form
    {
        return $form->schema([
            ToggleButtons::make('period')
                ->label('Periode')
                ->options(DashboardPeriod::options())
                ->default(DashboardPeriod::default()->value)
                ->grouped()
                ->required()
                ->columnSpanFull(),
        ]);
    }

    /** Sama pola dengan InboundOverview::getWidgetData() -- lihat komentar di sana. */
    public function getWidgetData(): array
    {
        return ['filters' => $this->filters];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('outboundOrder')
                ->label('Outbound Order')
                ->icon('heroicon-o-truck')
                ->url(fn () => OutboundOrderResource::getUrl('create')),
        ];
    }
}
