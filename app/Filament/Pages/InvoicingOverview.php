<?php

namespace App\Filament\Pages;

use App\DashboardPeriod;
use App\Filament\Resources\InvoiceResource;
use App\Filament\Widgets\InvoiceStatusChartWidget;
use App\Filament\Widgets\InvoicingOverviewStatsWidget;
use App\Filament\Widgets\RevenueChartWidget;
use App\Models\Invoice;
use Filament\Actions\Action;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Form;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Pages\Page;
use Illuminate\Support\Collection;

class InvoicingOverview extends Page
{
    use HasFiltersForm;

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationGroup = 'Invoicing';

    protected static ?string $navigationLabel = 'Overview';

    protected static ?int $navigationSort = -2;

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

    /**
     * Insight batch (2026-09-02) -- aging piutang, bukan cuma total
     * gabungan. TIDAK ADA kolom due_date di skema `invoices` -- bucket
     * ini dihitung dari umur `periode_akhir` (akhir periode billing),
     * proxy yang paling masuk akal yang tersedia, BUKAN tanggal jatuh
     * tempo sungguhan (sama definisi dengan AttentionWidget di Dashboard,
     * satu keputusan yang sama dipakai konsisten).
     *
     * @var array{'0-30': float, '31-60': float, '61-90': float, '90+': float}
     */
    public array $agingBuckets;

    /**
     * Insight batch (2026-09-02) -- top customer by NILAI invoice
     * (SEMUA status, tahun berjalan), beda sudut pandang dari
     * "Piutang per Pelanggan" di atas (yang cuma status Terbit/belum
     * lunas) -- ini gambaran "siapa pelanggan paling besar nilainya",
     * bukan cuma yang masih nunggak.
     *
     * @var Collection<int, array{customer: string, total: float}>
     */
    public Collection $topCustomersByValueThisYear;

    public function mount(): void
    {
        // Review #1 D-5 (2026-09-02): invoice Draft belum ditagihkan ke
        // customer, jadi belum benar-benar "piutang" -- prd.md §9.2 minta
        // "laporan piutang sederhana (invoice belum lunas per customer)",
        // dan yang sudah lewat dari draft (siap/sudah ditagih) hanya
        // status Terbit. Lunas juga dikecualikan (sudah dibayar).
        $terbitInvoices = Invoice::query()
            ->where('status', 'terbit')
            ->with('customer')
            ->get();

        $this->outstandingByCustomer = $terbitInvoices
            ->groupBy('customer_id')
            ->map(fn ($invoices) => [
                'customer' => $invoices->first()->customer->nama,
                'total' => (float) $invoices->sum('total'),
            ])
            ->sortByDesc('total')
            ->values();

        $this->agingBuckets = ['0-30' => 0.0, '31-60' => 0.0, '61-90' => 0.0, '90+' => 0.0];

        foreach ($terbitInvoices as $invoice) {
            // Bug ditemukan & diperbaiki (2026-09-02, sweep menyeluruh):
            // diffInDays(now()) menghasilkan angka desimal (periode_akhir
            // kolom DATE jam 00:00:00, now() jam SEKARANG) -- BUKAN cuma
            // kosmetik di sini, bisa salah bucket persis di angka
            // perbatasan (invoice umur "30 hari pas" bisa kehitung 30.4
            // hari tergantung jam berapa cron/request jalan, kebobol
            // masuk bucket 31-60 padahal harusnya masih 0-30). today()
            // sudah midnight, hasil hitungan selalu bilangan bulat.
            $umurHari = $invoice->periode_akhir->diffInDays(today());

            $bucket = match (true) {
                $umurHari <= 30 => '0-30',
                $umurHari <= 60 => '31-60',
                $umurHari <= 90 => '61-90',
                default => '90+',
            };

            $this->agingBuckets[$bucket] += (float) $invoice->total;
        }

        $this->topCustomersByValueThisYear = Invoice::query()
            ->whereYear('created_at', now()->year)
            ->with('customer')
            ->get()
            ->groupBy('customer_id')
            ->map(fn ($invoices) => [
                'customer' => $invoices->first()->customer->nama,
                'total' => (float) $invoices->sum('total'),
            ])
            ->sortByDesc('total')
            ->values()
            ->take(5);
    }

    protected function getHeaderWidgets(): array
    {
        // Kolom default Page (2) sudah pas: InvoicingOverviewStatsWidget
        // punya columnSpan 'full' bawaan StatsOverviewWidget (ambil satu
        // baris sendiri), InvoiceStatusChartWidget & RevenueChartWidget
        // default columnSpan 1 (nyusul berdampingan setengah lebar --
        // doughnut & bar chart lebih pas tidak full-bleed).
        return [InvoicingOverviewStatsWidget::class, InvoiceStatusChartWidget::class, RevenueChartWidget::class];
    }

    public function getSubheading(): string
    {
        return 'Ringkasan invoicing & piutang pelanggan — '.$this->period()->rangeLabel().'.';
    }

    protected function period(): DashboardPeriod
    {
        return DashboardPeriod::fromFilter($this->filters['period'] ?? null);
    }

    /**
     * Sama pola dengan InboundOverview::filtersForm(). InvoiceStatusChartWidget
     * (doughnut Draft/Terbit/Lunas) TETAP snapshot -- itu status PIPELINE
     * invoice sekarang, bukan sesuatu yang "terjadi" di rentang tanggal
     * (sama alasan CageStatusChartWidget di Home). Yang ikut filter:
     * kartu "Invoice {periode}" di InvoicingOverviewStatsWidget & seluruh
     * RevenueChartWidget (sekarang bucket per periode, bukan 6 bulan tetap).
     */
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

    public function getWidgetData(): array
    {
        return ['filters' => $this->filters];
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
