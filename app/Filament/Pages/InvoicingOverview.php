<?php

namespace App\Filament\Pages;

use App\Models\Invoice;
use App\Models\RateCard;
use Filament\Pages\Page;
use Illuminate\Support\Collection;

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

    /** @var Collection<int, array{customer: string, total: float}> */
    public Collection $outstandingByCustomer;

    public int $totalRateCards;

    public function mount(): void
    {
        $this->invoicesThisMonth = Invoice::whereMonth('created_at', now()->month)->whereYear('created_at', now()->year)->count();
        $this->draftInvoices = Invoice::where('status', 'draft')->count();
        $this->issuedInvoices = Invoice::where('status', 'terbit')->count();
        $this->paidInvoices = Invoice::where('status', 'lunas')->count();

        // Review #1 D-5 (2026-09-02): invoice Draft belum ditagihkan ke
        // customer, jadi belum benar-benar "piutang" -- prd.md §9.2 minta
        // "laporan piutang sederhana (invoice belum lunas per customer)",
        // dan yang sudah lewat dari draft (siap/sudah ditagih) hanya
        // status Terbit. Lunas juga dikecualikan (sudah dibayar).
        $this->outstandingByCustomer = Invoice::query()
            ->where('status', 'terbit')
            ->with('customer')
            ->get()
            ->groupBy('customer_id')
            ->map(fn ($invoices) => [
                'customer' => $invoices->first()->customer->nama,
                'total' => (float) $invoices->sum('total'),
            ])
            ->sortByDesc('total')
            ->values();

        $this->outstandingReceivables = (float) $this->outstandingByCustomer->sum('total');
        $this->totalRateCards = RateCard::count();
    }
}
