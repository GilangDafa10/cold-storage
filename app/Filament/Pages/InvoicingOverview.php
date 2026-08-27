<?php

namespace App\Filament\Pages;

use App\Models\Invoice;
use App\Models\RateCard;
use Filament\Pages\Page;

class InvoicingOverview extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationGroup = 'Invoicing';

    protected static ?string $navigationLabel = 'Overview';

    protected static ?int $navigationSort = -1;

    protected static ?string $title = 'Overview Invoicing';

    protected static string $view = 'filament.pages.invoicing-overview';

    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    public int $invoicesThisMonth;

    public int $draftInvoices;

    public int $issuedInvoices;

    public int $paidInvoices;

    public float $outstandingReceivables;

    public int $totalRateCards;

    public function mount(): void
    {
        $this->invoicesThisMonth = Invoice::whereMonth('created_at', now()->month)->whereYear('created_at', now()->year)->count();
        $this->draftInvoices = Invoice::where('status', 'draft')->count();
        $this->issuedInvoices = Invoice::where('status', 'terbit')->count();
        $this->paidInvoices = Invoice::where('status', 'lunas')->count();
        $this->outstandingReceivables = (float) Invoice::whereIn('status', ['draft', 'terbit'])->sum('total');
        $this->totalRateCards = RateCard::count();
    }
}
