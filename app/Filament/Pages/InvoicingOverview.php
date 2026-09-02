<?php

namespace App\Filament\Pages;

use App\Filament\Resources\InvoiceResource;
use App\Filament\Widgets\InvoiceStatusChartWidget;
use App\Filament\Widgets\InvoicingOverviewStatsWidget;
use App\Models\Invoice;
use Filament\Actions\Action;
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

    // UI redesign Fase 3 (2026-09-02): 6 kartu angka pindah ke
    // InvoicingOverviewStatsWidget, breakdown status ke
    // InvoiceStatusChartWidget (doughnut) -- lihat catatan di kedua
    // widget itu. "Piutang per Pelanggan" TETAP di sini (bukan widget)
    // karena isinya baris dinamis per customer, bukan angka tunggal.
    /** @var Collection<int, array{customer: string, total: float}> */
    public Collection $outstandingByCustomer;

    public function mount(): void
    {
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
    }

    protected function getHeaderWidgets(): array
    {
        // Kolom default Page (2) sudah pas: InvoicingOverviewStatsWidget
        // punya columnSpan 'full' bawaan StatsOverviewWidget (ambil satu
        // baris sendiri), InvoiceStatusChartWidget default columnSpan 1
        // (nyusul di baris berikutnya, setengah lebar -- doughnut chart
        // lebih pas tidak full-bleed).
        return [InvoicingOverviewStatsWidget::class, InvoiceStatusChartWidget::class];
    }

    public function getSubheading(): string
    {
        return 'Ringkasan invoicing & piutang pelanggan.';
    }

    protected function getHeaderActions(): array
    {
        // InvoiceResource sengaja TIDAK punya halaman 'create' -- invoice
        // dibuat lewat action "Generate Invoice Bulanan" (modal) di
        // header tabel Daftar Invoice (InvoiceResource::table()), bukan
        // form create terpisah. Tombol ini nunjuk ke situ, bukan ke
        // getUrl('create') yang memang tidak pernah ada.
        return [
            Action::make('invoice')
                ->label('Buat Invoice')
                ->icon('heroicon-o-document-plus')
                ->url(fn () => InvoiceResource::getUrl('index')),
        ];
    }
}
