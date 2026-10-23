<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\InteractsWithBoundedPdfExport;
use App\Filament\Concerns\InteractsWithReportLayout;
use App\Filament\Exports\CageExporter;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Product;
use App\Support\LocationCode;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Laporan Aging Stock (bagian dari screen 17, prd.md §5.5) — umur simpan
 * tiap cage (hari), dasar kontrol FIFO & referensi billing. Slice
 * Developer A saja (stock, aging) — perhitungan invoice/periode 30 hari
 * sungguhan tetap punya Developer B (prd.md §5.6), laporan ini cuma
 * menampilkan umur mentah dalam hari, BUKAN status billing.
 */
class LaporanAgingStock extends Page implements HasTable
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

    protected static ?string $navigationIcon = 'heroicon-o-clock';

    protected static ?string $navigationGroup = 'Laporan';

    protected static ?string $navigationLabel = 'Aging Stock';

    // Review #1 3.6: URL Inggris, teks layar Indonesia.
    protected static ?string $slug = 'aging-stock-report';

    protected static ?string $title = 'Laporan Aging Stock';

    /**
     * Review 2 Y13 (2026-09-07): 6 halaman Laporan digabung jadi 1 menu
     * sidebar ("Laporan", lihat LaporanStockByLocation -- yang jadi
     * pintu masuk grup ini) dengan navigasi tab lintas-halaman (lihat
     * `filament.pages.partials.laporan-tabs`). Route & class ini TIDAK
     * dihapus/digabung secara teknis (tetap page & Livewire component
     * terpisah, kolom/filter/export masing-masing tidak disentuh sama
     * sekali -- nol risiko regresi ke logic yang sudah teruji), cuma
     * tidak lagi didaftarkan sebagai item sidebar sendiri.
     */
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    protected static string $view = 'filament.pages.laporan-aging-stock';

    protected array $extraBodyAttributes = ['class' => 'wms-reports-screen'];

    public function getSubheading(): string
    {
        return 'Prioritaskan pemeriksaan stok berdasarkan lama penyimpanan.';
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
            ->query(fn () => $this->reportPeriodQuery(LaporanStockByLocation::reportQuery()))
            ->columns([
                Tables\Columns\TextColumn::make('cage_id')->label('Cage Number')->fontFamily('mono')
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('cageAsset', fn (Builder $q) => $q->where('kode', 'like', "%{$search}%"))),
                Tables\Columns\TextColumn::make('product.kode')->label('Product')->searchable(),
                Tables\Columns\TextColumn::make('customer.nama')->label('Pelanggan')->sortable(),
                Tables\Columns\TextColumn::make('location.kode')->formatStateUsing(fn (?string $state) => LocationCode::html($state))->label('Location'),
                Tables\Columns\TextColumn::make('tgl_masuk')->label('Tgl Masuk')->date('d/m/Y')->sortable(),
                Tables\Columns\TextColumn::make('aging_hari')
                    ->label('Aging (Hari)')
                    ->state(fn (Cage $record) => $record->tgl_masuk->startOfDay()->diffInDays(now()->startOfDay()))
                    ->badge()
                    ->color(fn ($state) => match (true) {
                        $state >= 30 => 'danger',
                        $state >= 20 => 'warning',
                        default => 'success',
                    }),
                Tables\Columns\TextColumn::make('jumlah_dus_sisa')->label('Jml Dus')->numeric()->alignEnd(),
                // Review 3 S3 -- 2 desimal eksplisit (lihat AppServiceProvider::boot()).
                Tables\Columns\TextColumn::make('net_kg')->label('Berat Bersih (kg)')->numeric(2)->alignEnd(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('customer_id')
                    ->placeholder('Semua pelanggan')
                    ->modifyFormFieldUsing(fn (\Filament\Forms\Components\Select $field) => $field
                        ->hiddenLabel()
                        ->extraInputAttributes(['aria-label' => $field->getLabel()]))
                    ->searchable()
                    ->label('Pelanggan')
                    ->options(fn () => Customer::pluck('nama', 'id')),
                Tables\Filters\SelectFilter::make('product_id')
                    ->placeholder('Semua produk')
                    ->modifyFormFieldUsing(fn (\Filament\Forms\Components\Select $field) => $field
                        ->hiddenLabel()
                        ->extraInputAttributes(['aria-label' => $field->getLabel()]))
                    ->searchable()
                    ->label('Produk')
                    ->options(fn () => Product::pluck('kode', 'id')),
                Tables\Filters\SelectFilter::make('location_id')
                    ->placeholder('Semua lokasi')
                    ->modifyFormFieldUsing(fn (\Filament\Forms\Components\Select $field) => $field
                        ->hiddenLabel()
                        ->extraInputAttributes(['aria-label' => $field->getLabel()]))
                    ->searchable()
                    ->label('Lokasi')
                    ->options(fn () => Location::pluck('kode', 'id')),
            ])
            ->headerActions([
                Tables\Actions\ExportAction::make()
                    ->label('Export Excel')
                    ->modalHeading('Export umur simpan stok')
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

                        $pdf = Pdf::loadView('pdf.laporan-aging-stock', ['rows' => $rows])
                            ->setPaper('a4', 'portrait');

                        return response()->streamDownload(
                            fn () => print ($pdf->output()),
                            'laporan-aging-stock-'.now()->format('Ymd-His').'.pdf'
                        );
                    }),
            ])
            // Review #1 T-2 (2026-08-31): link ke detail Cage, sama seperti
            // LaporanStockByLocation.
            ->actions([
                Tables\Actions\Action::make('lihatDetail')
                    ->label('Detail')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->action(fn (Cage $record, $livewire) => $livewire->dispatch('open-record-drawer', kind: 'cage', id: $record->id)),
            ])
            // Tgl masuk paling lama duluan = umur paling tua duluan, dasar
            // kontrol FIFO (prd.md §5.5) — proxy ke kolom asli tgl_masuk
            // karena aging_hari adalah nilai turunan, bukan kolom DB.
            ->defaultSort('tgl_masuk', 'asc');
    }
}
