<?php

namespace App\Filament\Pages;

use App\CageStatus;
use App\Filament\Concerns\InteractsWithBoundedPdfExport;
use App\Filament\Concerns\InteractsWithReportLayout;
use App\Filament\Exports\CageExporter;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Product;
use App\Services\StockEligibilityService;
use App\Support\LocationCode;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Laporan Stock by Location (bagian dari screen 17, prd.md §5.5) — slice
 * Developer A saja (stock, lokasi). JANGAN tambah kolom/data dari sisi
 * Outbound/Movement/Invoicing di sini (AGENTS-developer-A.md §2).
 *
 * Kolom mengikuti tabel di prd.md §5.5, format persis mengikuti laporan
 * fisik yang sudah dipakai pemilik BELUM diverifikasi (belum ada contoh
 * fisik) — struktur kolom sudah sesuai daftar prd.md, tapi urutan/layout
 * visual bisa perlu disesuaikan begitu ada referensi asli.
 */
class LaporanStockByLocation extends Page implements HasTable
{
    use InteractsWithBoundedPdfExport;
    use InteractsWithReportLayout;
    use InteractsWithTable;

    /**
     * Layar back office (prd.md §4) — Forklift Driver/Gate Security
     * dibatasi "HANYA" ke layar scan mereka, jadi tidak termasuk ini.
     */
    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $navigationGroup = 'Laporan';

    // Review 2 Y13 (2026-09-07): 6 halaman Laporan (Stock by Location,
    // Aging Stock, Okupansi, Outbound, Movement Log, Inbound) digabung
    // jadi SATU menu sidebar "Laporan" dengan navigasi tab di dalamnya
    // (lihat `filament.pages.partials.laporan-tabs`, disertakan di
    // blade tiap halaman). Halaman ini (Stock by Location) yang jadi
    // pintu masuknya -- dipilih karena laporan paling sering dipakai
    // (flagship), bukan alfabetis. 5 halaman lain: shouldRegisterNavigation()
    // => false (tetap ada route & class-nya, cuma tidak lagi di sidebar
    // sendiri-sendiri). Label sidebar diganti dari "Stock by Location"
    // jadi "Laporan" -- judul halaman ($title di bawah) TETAP "Laporan
    // Stock by Location" (tab bar yang membedakan konteksnya).
    protected static ?string $navigationLabel = 'Laporan';

    // Review #1 3.6: URL Inggris, teks layar Indonesia.
    protected static ?string $slug = 'stock-by-location-report';

    protected static ?string $title = 'Laporan Stock by Location';

    protected static string $view = 'filament.pages.laporan-stock-by-location';

    protected array $extraBodyAttributes = ['class' => 'wms-reports-screen wms-stock-location-report'];

    public function getSubheading(): string
    {
        return 'Pantau saldo fisik, reservasi, dan kondisi stok pada lokasi penyimpanan.';
    }

    /**
     * Review 3 P5 (2026-09-08): sidebar kehilangan status aktif ("active
     * sidebar items: NONE") begitu pindah ke salah satu dari 6 tab
     * saudaranya (Inbound/Outbound/Aging Stock/Okupansi/Movement Log/
     * Piutang) -- kelas bug SAMA dengan InvoiceResource & OutboundOrderResource
     * (lihat catatan lengkap di InvoiceResource::getNavigationItems()):
     * halaman ini pemegang item sidebar "Laporan" (flagship, lihat
     * komentar $navigationLabel di atas), tapi default
     * `Page::getNavigationItemActiveRoutePattern()` cuma cocok route
     * MILIK class ini sendiri (`stock-by-location-report`) -- 6 tab
     * lainnya class Page TERPISAH, tidak pernah ikut cocok, padahal
     * secara konsep semuanya masih "di dalam" menu Laporan yang sama
     * (satu tab bar, `filament.pages.partials.laporan-tabs`).
     */
    public static function getNavigationItems(): array
    {
        return [
            NavigationItem::make(static::getNavigationLabel())
                ->group(static::getNavigationGroup())
                ->parentItem(static::getNavigationParentItem())
                ->icon(static::getNavigationIcon())
                ->activeIcon(static::getActiveNavigationIcon())
                ->isActiveWhen(fn () => request()->routeIs(
                    static::getRouteName(),
                    LaporanInbound::getRouteName(),
                    LaporanOutbound::getRouteName(),
                    LaporanAgingStock::getRouteName(),
                    LaporanOkupansi::getRouteName(),
                    LaporanMovementLog::getRouteName(),
                    LaporanPiutang::getRouteName(),
                ))
                ->badge(static::getNavigationBadge(), color: static::getNavigationBadgeColor())
                ->badgeTooltip(static::getNavigationBadgeTooltip())
                ->sort(static::getNavigationSort())
                ->url(static::getNavigationUrl()),
        ];
    }

    /** Cage yang dianggap "di lokasi" untuk laporan ini — bukan PENDING (belum ditaruh) atau OUT (sudah keluar). */
    public static function reportQuery(): Builder
    {
        return Cage::query()
            ->whereIn('status', [CageStatus::STORED, CageStatus::PARTIAL, CageStatus::PICKED])
            ->withAllocatedDus()->withAllocatedKg()
            ->with(['product', 'customer', 'location', 'palletType', 'inboundOrder', 'cageAsset']);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(null)
            ->emptyStateHeading('Tidak ada data sesuai pilihan')
            ->emptyStateDescription('Coba ubah pencarian atau filter laporan untuk melihat data lainnya.')
            ->emptyStateIcon('heroicon-o-document-magnifying-glass')
            ->searchPlaceholder('Cari di laporan')
            ->inlineFilters()
            ->query(fn () => $this->reportPeriodQuery(static::reportQuery()))
            ->columns([
                Tables\Columns\TextColumn::make('cage_id')->label('Cage ID')->weight('bold')->color('primary')->fontFamily('mono')
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('cageAsset', fn (Builder $q) => $q->where('kode', 'like', "%{$search}%"))),
                Tables\Columns\TextColumn::make('product.kode')->label('SKU')->searchable(),
                Tables\Columns\TextColumn::make('location.kode')->formatStateUsing(fn (?string $state) => LocationCode::html($state))->label('Lokasi')->sortable(),
                Tables\Columns\TextColumn::make('jumlah_dus_sisa')->label('Saldo Fisik Tercatat (dus)')->weight('bold')->numeric()->alignEnd()->sortable(),
                Tables\Columns\TextColumn::make('reserved_dus')->label('Direservasi (dus)')
                    ->state(fn (Cage $record) => app(StockEligibilityService::class)->quantities($record)['reserved_dus'])->numeric()->alignEnd(),
                Tables\Columns\TextColumn::make('unreserved_dus')->label('Bebas Reservasi (dus)')
                    ->state(fn (Cage $record) => app(StockEligibilityService::class)->quantities($record)['unreserved_dus'])->weight('bold')->numeric()->alignEnd(),
                Tables\Columns\TextColumn::make('net_kg')->label('Berat Sisa (kg)')->numeric(2)->alignEnd()->sortable(),
                Tables\Columns\TextColumn::make('reserved_kg')->label('Direservasi tanpa dus (kg)')
                    ->state(fn (Cage $record) => app(StockEligibilityService::class)->quantities($record)['reserved_kg'] ?? null)
                    ->numeric(2)->alignEnd()->placeholder('—')->toggleable(),
                Tables\Columns\TextColumn::make('unreserved_kg')->label('Bebas Reservasi tanpa dus (kg)')
                    ->state(fn (Cage $record) => app(StockEligibilityService::class)->quantities($record)['unreserved_kg'] ?? null)
                    ->numeric(2)->alignEnd()->placeholder('—')->toggleable(),
                Tables\Columns\TextColumn::make('stock_status')
                    ->label('Kondisi Stok')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'Normal' => 'success',
                        'Hold' => 'warning',
                        'Damaged' => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('expiry_date')->label('Kedaluwarsa')->date('d/m/Y')->extraCellAttributes(fn (Cage $record): array => ['class' => app(StockEligibilityService::class)->isExpired($record) ? 'wms-report-expired' : ''])->color(fn (Cage $record) => app(StockEligibilityService::class)->isExpired($record) ? 'danger' : null)->toggleable(),
                Tables\Columns\TextColumn::make('auto_pickable_dus')->label('Syarat Dasar Auto-pick (dus)')
                    ->state(fn (Cage $record) => app(StockEligibilityService::class)->quantities($record)['auto_pickable_dus'])->numeric()->alignEnd(),
                Tables\Columns\TextColumn::make('expiry_status')->label('Status Expiry')->wrap()->toggleable(isToggledHiddenByDefault: true)
                    ->state(fn (Cage $record) => app(StockEligibilityService::class)->expiryLabel($record))
                    ->color(fn (Cage $record) => app(StockEligibilityService::class)->isExpired($record) ? 'danger' : null),
                Tables\Columns\TextColumn::make('customer.nama')->label('Pelanggan')->wrap()->toggleable(isToggledHiddenByDefault: true)->sortable(),
                Tables\Columns\TextColumn::make('product.deskripsi')->label('Deskripsi')->wrap()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('product.pallet_denomination')->label('Isi Palet (dus)')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('nomor_code')->label('Code')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('product.uom')->label('Satuan')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('lot_no')->label('Nomor Lot')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('inboundOrder.tanggal')->label('Tanggal Dokumen')->date('d/m/Y')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('inboundOrder.asn_no')->label('No. ASN')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->toggleColumnsTriggerAction(fn ($action) => $action->label('Kolom')->button())
            ->filters([
                Tables\Filters\SelectFilter::make('customer_id')
                    ->placeholder('Semua pelanggan')
                    ->modifyFormFieldUsing(fn (Select $field) => $field
                        ->hiddenLabel()
                        ->extraInputAttributes(['aria-label' => $field->getLabel()]))
                    ->searchable()
                    ->label('Pelanggan')
                    ->options(fn () => Customer::pluck('nama', 'id')),
                Tables\Filters\SelectFilter::make('product_id')
                    ->placeholder('Semua produk')
                    ->modifyFormFieldUsing(fn (Select $field) => $field
                        ->hiddenLabel()
                        ->extraInputAttributes(['aria-label' => $field->getLabel()]))
                    ->searchable()
                    ->label('Produk')
                    ->options(fn () => Product::pluck('kode', 'id')),
                Tables\Filters\SelectFilter::make('location_id')
                    ->placeholder('Semua lokasi')
                    ->modifyFormFieldUsing(fn (Select $field) => $field
                        ->hiddenLabel()
                        ->extraInputAttributes(['aria-label' => $field->getLabel()]))
                    ->searchable()
                    ->label('Lokasi')
                    ->options(fn () => Location::pluck('kode', 'id')),
                Tables\Filters\Filter::make('tgl_masuk')
                    ->form([
                        DatePicker::make('dari')->label('Tanggal Masuk Dari'),
                        DatePicker::make('sampai')->label('Tanggal Masuk Sampai'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['dari'] ?? null, fn (Builder $q, $date) => $q->where('tgl_masuk', '>=', $date))
                            ->when($data['sampai'] ?? null, fn (Builder $q, $date) => $q->where('tgl_masuk', '<', Carbon::parse($date)->addDay()->toDateString()));
                    }),
            ])
            ->headerActions([
                Tables\Actions\ExportAction::make()
                    ->label('Export Excel')
                    ->modalHeading('Export stok per lokasi')
                    ->modalDescription('Ekspor seluruh hasil pencarian dan filter, termasuk data pada halaman tabel lainnya. File tersedia melalui notifikasi setelah selesai diproses.')
                    ->modalSubmitActionLabel('Mulai export')
                    ->modalWidth('2xl')
                    ->stickyModalHeader()
                    ->stickyModalFooter()
                    ->exporter(CageExporter::class)
                    ->formats(fn (array $arguments): array => [($arguments['format'] ?? 'xlsx') === 'csv' ? ExportFormat::Csv : ExportFormat::Xlsx]),
                Tables\Actions\Action::make('exportPdf')
                    ->label('Export PDF')
                    ->color('gray')
                    ->icon('heroicon-o-document-arrow-down')
                    ->action(function () {
                        if (($rows = $this->getBoundedPdfRows()) === null) {
                            return;
                        }

                        $pdf = Pdf::loadView('pdf.laporan-stock-by-location', ['rows' => $rows])
                            ->setPaper('a4', 'landscape');

                        return response()->streamDownload(
                            fn () => print ($pdf->output()),
                            'laporan-stock-by-location-'.now()->format('Ymd-His').'.pdf'
                        );
                    }),
            ])
            // Review #1 T-2 (2026-08-31): "Klik cage → lihat detailnya" --
            // dulu semua sel di laporan ini teks statis, tidak bisa diklik.
            ->actions([
                Tables\Actions\Action::make('lihatDetail')
                    ->label('Detail')
                    ->icon('heroicon-o-eye')
                    ->color('info')
                    ->action(fn (Cage $record, $livewire) => $livewire->dispatch('open-record-drawer', kind: 'cage', id: $record->id)),
            ])
            ->defaultSort('tgl_masuk');
    }
}
