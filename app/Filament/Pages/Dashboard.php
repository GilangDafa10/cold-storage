<?php

namespace App\Filament\Pages;

use App\DashboardPeriod;
use App\Filament\Widgets\AttentionWidget;
use App\Filament\Widgets\CageStatusChartWidget;
use App\Filament\Widgets\GoodsFlowChartWidget;
use App\Filament\Widgets\InboundTrendChartWidget;
use App\Filament\Widgets\InvoiceStatusChartWidget;
use App\Filament\Widgets\OccupancyChartWidget;
use App\Filament\Widgets\OperationalOverviewWidget;
use App\Filament\Widgets\OutboundTrendChartWidget;
use App\Filament\Widgets\PutawayInflowChartWidget;
use App\Filament\Widgets\RecentActivityWidget;
use App\Filament\Widgets\RevenueChartWidget;
use App\Filament\Widgets\StockByCustomerWidget;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Form;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Widgets\Widget;
use Filament\Widgets\WidgetConfiguration;

class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    // User minta judul "Dasbor" (terjemahan bawaan Filament untuk locale
    // 'id', lihat vendor/filament/filament/resources/lang/id/pages/dashboard.php
    // -- BUKAN teks yang kita tulis sendiri) diganti jadi "Home". Nav
    // label & page heading keduanya fallback ke $title kalau di-set
    // (lihat Filament\Pages\Dashboard::getNavigationLabel()/getTitle()),
    // jadi cukup override properti ini, tidak perlu sentuh file
    // terjemahan vendor.
    protected static ?string $title = 'Home';

    protected static ?string $navigationIcon = 'heroicon-o-squares-2x2';

    protected static string $view = 'filament.pages.dashboard';

    public function getSubheading(): string
    {
        return 'Ringkasan operasional cold storage — '.$this->period()->rangeLabel().'.';
    }

    protected function period(): DashboardPeriod
    {
        return DashboardPeriod::fromFilter($this->filters['period'] ?? null);
    }

    /**
     * Filter periode Home (2026-09-04, user: "jangan today aja, bisa di
     * set hari ini 7 hari 1 bulan 1 tahun"). Pakai `HasFiltersForm`
     * bawaan Filament, BUKAN properti Livewire + tombol tulis tangan
     * sendiri -- trait itu yang otomatis mengalirkan state filter ke
     * SEMUA widget Dashboard (lihat vendor/filament/filament/resources/
     * views/pages/dashboard.blade.php: `['filters' => $this->filters]`
     * ikut dikirim sebagai data widget), dan properti `$filters` di sisi
     * widget ditandai `#[Reactive]` sehingga widget dirender ulang
     * begitu tombol diklik -- tanpa reload halaman, tanpa event manual.
     *
     * `ToggleButtons` + `->grouped()` (bukan Select dropdown) supaya
     * tampil sebagai deretan pil bersambung -- sama pola dengan filter
     * periode di referensi Ocean AI Management System yang dipakai user
     * ("Semua / 7D / 30D / Bulan").
     *
     * Widget yang IKUT filter ini cuma yang angkanya memang punya
     * dimensi waktu (lihat trait HasDashboardPeriod). Widget snapshot
     * (sebaran status cage, perlu perhatian, berat per pelanggan,
     * aktivitas terbaru) sengaja tidak ikut -- alasannya ditulis di
     * masing-masing widget.
     */
    public function filtersForm(Form $form): Form
    {
        return $form->schema([
            ToggleButtons::make('period')
                ->label('Periode')
                ->options(DashboardPeriod::options())
                ->default(DashboardPeriod::default()->value)
                ->grouped()
                // `required()` supaya tidak ada state "tidak ada yang
                // dipilih" -- ToggleButtons non-multiple bisa di-unselect
                // dengan mengklik tombol yang sedang aktif, dan periode
                // kosong bukan kondisi yang punya arti di sini.
                ->required()
                ->columnSpanFull(),
        ]);
    }

    /**
     * Kolom 3 (default Filament 2) supaya grafik utama "Arus Barang"
     * bisa ambil 2 kolom dan doughnut sebaran status 1 kolom di
     * sebelahnya -- baris grafik jadi seimbang, bukan dua kotak sama
     * besar yang salah satunya kosong melompong. Widget lebar penuh
     * (kartu angka, tabel) tidak terpengaruh, columnSpan-nya sudah
     * 'full'.
     */
    public function getColumns(): int|string|array
    {
        return ['default' => 1, 'md' => 2, 'xl' => 3];
    }

    /**
     * UI redesign Fase 2/3 (2026-09-02) -- bug nyata ketemu SETELAH
     * deploy, dicek langsung lewat browser sungguhan (bukan kesalahan
     * subclass Dashboard ini): `Filament\Pages\Dashboard::getWidgets()`
     * bawaan balikin `Filament::getWidgets()` -- LITERAL SEMUA widget
     * yang ke-register di panel (lewat `discoverWidgets()`), bukan cuma
     * yang memang dimaksudkan untuk Dashboard. Sebelum Fase 3 ini cuma
     * kebetulan aman karena cuma ada 2 widget se-panel (OperationalOverviewWidget,
     * StockByCustomerWidget), keduanya memang untuk Dashboard. Begitu
     * Fase 3 nambah 6 widget baru untuk halaman Overview lain
     * (Inbound/Outbound/Invoicing/Putaway), SEMUANYA otomatis ikut
     * nongol di Dashboard juga -- bukan yang dimaksud. Override eksplisit
     * ke daftar aslinya, BUKAN `Filament::getWidgets()` mentah.
     *
     * @return array<class-string<Widget> | WidgetConfiguration>
     */
    public function getWidgets(): array
    {
        return array_merge(...array_values($this->getWidgetGroups()));
    }

    /** @return array<string, array<class-string<Widget>>> */
    public function getWidgetGroups(): array
    {
        return [
            'summary' => [OperationalOverviewWidget::class],
            'primary' => [GoodsFlowChartWidget::class, CageStatusChartWidget::class],
            'attention' => [AttentionWidget::class],
            'trends' => [
                InboundTrendChartWidget::class,
                OutboundTrendChartWidget::class,
                PutawayInflowChartWidget::class,
                RevenueChartWidget::class,
                OccupancyChartWidget::class,
                InvoiceStatusChartWidget::class,
            ],
            'stock' => [StockByCustomerWidget::class],
            'activity' => [RecentActivityWidget::class],
        ];
    }
}
