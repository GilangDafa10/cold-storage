<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\InteractsWithBoundedPdfExport;
use App\Filament\Concerns\InteractsWithReportLayout;
use App\Filament\Concerns\InteractsWithReportTable as InteractsWithTable;
use App\Filament\Exports\InboundOrderExporter;
use App\Filament\Support\CompanyIdentityWarning;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Laporan Inbound (screen 17, prd.md §5.5: "Inbound | Per periode / per
 * order").
 *
 * prd.md cuma kasih frasa pendek "Per periode / per order" tanpa
 * spesifikasi kolom eksplisit (beda dengan Stock by Location/Aging/
 * Okupansi). Interpretasi yang dipakai: satu baris = satu Inbound Order
 * (memenuhi "per order"), dengan filter tanggal untuk memenuhi "per
 * periode" — ringkasan jumlah cage/dus/berat per order, bukan detail per
 * cage (itu sudah ada di Laporan Stock by Location kalau order-nya masih
 * aktif, atau Kartu Stock/Movement Log untuk riwayat).
 *
 * **Dikonfirmasi pemilik proyek (2026-09-08, Review 3 P6)**: bentuk di
 * atas sudah pas, tidak perlu direvisi. Sebelumnya ada banner "DRAFT —
 * belum dikonfirmasi" di halaman ini sendiri (terlihat klien) yang
 * menyebut prd.md secara literal -- reviewer menandai ini risiko kalau
 * kepakai demo ke klien. Sudah dihapus dari tampilan; pertanyaannya
 * sudah kejawab di komentar ini saja.
 */
class LaporanInbound extends Page implements HasTable
{
    use InteractsWithBoundedPdfExport;
    use InteractsWithReportLayout;
    use InteractsWithTable;

    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    protected static ?string $navigationIcon = 'heroicon-o-inbox-arrow-down';

    protected static ?string $navigationGroup = 'Laporan';

    protected static ?string $navigationLabel = 'Inbound';

    // Review #1 3.6: URL Inggris, teks layar Indonesia.
    protected static ?string $slug = 'inbound-report';

    protected static ?string $title = 'Laporan Inbound';

    // Review 2 Y13 (2026-09-07): digabung ke satu menu sidebar "Laporan"
    // (lihat LaporanStockByLocation) + navigasi tab -- komentar lengkap
    // di LaporanAgingStock.php.
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    protected static string $view = 'filament.pages.laporan-inbound';

    protected array $extraBodyAttributes = ['class' => 'wms-reports-screen'];

    public function getSubheading(): string
    {
        return 'Tinjau penerimaan pelanggan beserta jumlah cage, dus, dan berat masuk.';
    }

    public static function reportQuery(): Builder
    {
        return InboundOrder::query()
            ->withCount('cages')
            ->withSum('cages as total_dus', 'jumlah_dus_awal')
            ->withSum('cages as total_berat', Cage::inboundNetKgExpression())
            ->with(['customer', 'cages.product', 'cages.cageAsset']);
    }

    public function table(Table $table): Table
    {
        return $this->reportTable($table)
            ->heading(null)
            ->emptyStateHeading('Tidak ada data sesuai pilihan')
            ->emptyStateDescription('Coba ubah pencarian atau filter laporan untuk melihat data lainnya.')
            ->emptyStateIcon('heroicon-o-document-magnifying-glass')
            ->searchPlaceholder('Cari di laporan')
            ->inlineFilters()
            ->query(fn () => $this->reportPeriodQuery(static::reportQuery()))
            ->columns($this->reportColumns([
                Tables\Columns\TextColumn::make('no')->label('No. Order')->weight('bold')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('customer.nama')->label('Pelanggan')->sortable(),
                Tables\Columns\TextColumn::make('cages.product.kode')->label('SKU')->listWithLineBreaks()->distinctList()->placeholder('—'),
                Tables\Columns\TextColumn::make('cages.product.deskripsi')->label('Deskripsi')->listWithLineBreaks()->distinctList()->wrap()->placeholder('—'),
                Tables\Columns\TextColumn::make('cages.cageAsset.kode')->label('Cage')->listWithLineBreaks()->placeholder('—'),
                Tables\Columns\TextColumn::make('total_berat')->label('Berat Masuk (kg)')->numeric(2)->alignEnd(),
                Tables\Columns\TextColumn::make('total_dus')->label('Dus Masuk')->numeric()->alignEnd(),
                Tables\Columns\TextColumn::make('cages_count')->label('Jumlah Cage')->numeric()->alignEnd(),
                Tables\Columns\TextColumn::make('tanggal')->label('Tanggal')->date('d/m/Y')->sortable(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    // Review #1 3.3: dulu tampil mentah, sama seperti
                    // InboundOrderResource — lihat InboundOrder::statusLabel().
                    ->formatStateUsing(fn (string $state) => InboundOrder::statusLabel($state))
                    ->color(fn (string $state) => match ($state) {
                        'draft' => 'gray',
                        'proses' => 'warning',
                        'selesai' => 'success',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('supplier')->label('Supplier')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('container_no')->label('No. Container')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('asn_no')->label('No. ASN')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('plugin_jam')->label('Plug In (jam)')->numeric(2),
                Tables\Columns\TextColumn::make('overtime_jam')->label('Overtime (jam)')->numeric(2),
                Tables\Columns\TextColumn::make('created_at')->label('Dibuat')->dateTime('d/m/Y H:i'),
                Tables\Columns\TextColumn::make('updated_at')->label('Diperbarui')->dateTime('d/m/Y H:i'),
            ]))
            ->toggleColumnsTriggerAction(fn ($action) => $action->label('Kolom')->button())
            ->filters([
                Tables\Filters\SelectFilter::make('customer')
                    ->placeholder('Semua pelanggan')
                    ->modifyFormFieldUsing(fn (Select $field) => $field
                        ->hiddenLabel()
                        ->extraInputAttributes(['aria-label' => $field->getLabel()]))
                    ->searchable()
                    ->label('Pelanggan')
                    ->options(fn () => Customer::pluck('nama', 'id'))
                    ->query(fn (Builder $query, array $data) => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $query, $customerId) => $query->where('customer_id', $customerId)
                    )),
                Tables\Filters\SelectFilter::make('status')
                    ->placeholder('Semua status')
                    ->modifyFormFieldUsing(fn (Select $field) => $field
                        ->hiddenLabel()
                        ->extraInputAttributes(['aria-label' => $field->getLabel()]))
                    ->options([
                        'draft' => 'Draft',
                        'proses' => 'Proses',
                        'selesai' => 'Selesai',
                    ]),
                Tables\Filters\Filter::make('tanggal')
                    ->form([
                        DatePicker::make('dari')->label('Tanggal Dari'),
                        DatePicker::make('sampai')->label('Tanggal Sampai'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['dari'] ?? null, fn (Builder $q, $date) => $q->whereDate('tanggal', '>=', $date))
                            ->when($data['sampai'] ?? null, fn (Builder $q, $date) => $q->whereDate('tanggal', '<=', $date));
                    }),
            ])
            ->headerActions([
                Tables\Actions\ExportAction::make()
                    ->label('Export Excel')
                    ->modalHeading('Export riwayat penerimaan')
                    ->modalDescription('Ekspor seluruh hasil pencarian dan filter, termasuk data pada halaman tabel lainnya. File tersedia melalui notifikasi setelah selesai diproses.')
                    ->modalSubmitActionLabel('Mulai export')
                    ->modalWidth('2xl')
                    ->stickyModalHeader()
                    ->stickyModalFooter()
                    ->exporter(InboundOrderExporter::class)
                    ->formats(fn (array $arguments): array => [($arguments['format'] ?? 'xlsx') === 'csv' ? ExportFormat::Csv : ExportFormat::Xlsx]),
                Tables\Actions\Action::make('exportPdf')
                    ->label('Export PDF')
                    ->color('gray')
                    ->icon('heroicon-o-document-arrow-down')
                    ->action(function () {
                        if (($rows = $this->getBoundedPdfRows()) === null) {
                            return;
                        }

                        $pdf = Pdf::loadView('pdf.laporan-inbound', ['rows' => $rows])
                            ->setPaper('a4', 'landscape');

                        return response()->streamDownload(
                            fn () => print ($pdf->output()),
                            'laporan-inbound-'.now()->format('Ymd-His').'.pdf'
                        );
                    }),
            ])
            ->actions([
                CompanyIdentityWarning::confirmBeforePrint(
                    $this->reportAction('tandaTerima', 'Cetak tanda terima', 'heroicon-o-printer')
                        ->disabled(fn (InboundOrder $record) => ! $record->cages_count)
                        ->url(fn (InboundOrder $record) => $record->cages_count ? route('inbound-orders.receipt', $record) : null)
                        ->openUrlInNewTab()
                ),
                $this->reportAction('bukaOrder', 'Buka order inbound', 'heroicon-o-arrow-top-right-on-square')
                    ->url(fn (InboundOrder $record) => InboundWork::getUrl(['order' => $record->id])),
            ])
            ->defaultSort('tanggal', 'desc');
    }
}
