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
        return 3;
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
        return [
            OperationalOverviewWidget::class,
            // "Home dibagusin lagi" (2026-09-04): dua grafik sungguhan
            // di baris yang sama -- tren arus barang (ikut periode) &
            // sebaran status cage (snapshot). Sebelumnya Home tidak
            // punya grafik apa pun selain sparkline mini di dalam kartu
            // angka.
            GoodsFlowChartWidget::class,
            CageStatusChartWidget::class,
            // Review 2 Y13 (2026-09-07): 6 halaman "Overview" per grup
            // navigasi (Inbound/Putaway/Outbound/Invoicing/Master
            // Data/Laporan) dihapus -- tidak ada di daftar 18 layar
            // spec, dan isinya cuma kartu link ke menu yang SUDAH
            // kelihatan di sidebar saat itu juga (lihat PROGRESS.md,
            // Review 2 Y13). 4 dari 6 halaman itu (Inbound/Putaway/
            // Outbound/Invoicing) baru saja dipoles besar-besaran 3 hari
            // sebelumnya (commit 00887d4, 2026-09-04) dengan chart tren
            // baru yang sebelumnya TIDAK ADA di mana pun -- supaya kerja
            // itu tidak hilang percuma, ke-6 chart (bukan kartu
            // angka/tabel insight satu-off punya masing-masing halaman,
            // itu SENGAJA tidak ikut dipindah karena Home sudah punya
            // AttentionWidget/StockByCustomerWidget yang tumpang tindih
            // isinya) dipindah ke sini. MasterDataOverview & LaporanOverview
            // TIDAK menyumbang apa pun ke sini -- keduanya cuma hitungan
            // yang sudah 100% tercakup OperationalOverviewWidget di atas,
            // tidak ada chart/widget reusable milik mereka.
            InboundTrendChartWidget::class,
            OccupancyChartWidget::class,
            OutboundTrendChartWidget::class,
            InvoiceStatusChartWidget::class,
            PutawayInflowChartWidget::class,
            RevenueChartWidget::class,
            // Insight batch (2026-09-02): dua widget -- "Perlu
            // Perhatian" (cage Hold/Damaged, mendekati expiry, invoice
            // terlama belum lunas) & cuplikan aktivitas terbaru. Lihat
            // docblock masing-masing widget untuk detail & batasan data.
            AttentionWidget::class,
            StockByCustomerWidget::class,
            RecentActivityWidget::class,
        ];
    }
}
