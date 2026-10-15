<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\InteractsWithBoundedPdfExport;
use App\Filament\Exports\PickExporter;
use App\Filament\Resources\CageResource;
use App\Models\Customer;
use App\Models\OutboundOrder;
use App\Models\Pick;
use App\Models\Product;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Laporan Outbound (bagian screen 17, prd.md §5.5: "Outbound | Per periode
 * / per order"). Slice Developer B -- satu baris = satu pick (event
 * pengambilan cage), bukan satu baris per Outbound Order, lihat komentar
 * App\Filament\Exports\PickExporter untuk alasannya.
 *
 * Cuma pick yang SUDAH discan (picked_at terisi) yang dianggap "outbound"
 * -- baris pick list yang masih pending (belum discan) bukan pergerakan
 * barang sungguhan, jadi tidak masuk laporan ini.
 */
class LaporanOutbound extends Page implements HasTable
{
    use InteractsWithBoundedPdfExport;
    use InteractsWithTable;

    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $navigationGroup = 'Laporan';

    protected static ?string $navigationLabel = 'Outbound';

    // Review #1 3.6: URL Inggris, teks layar Indonesia.
    protected static ?string $slug = 'outbound-report';

    protected static ?string $title = 'Laporan Outbound';

    // Review 2 Y13 (2026-09-07): digabung ke satu menu sidebar "Laporan"
    // (lihat LaporanStockByLocation) + navigasi tab -- komentar lengkap
    // di LaporanAgingStock.php.
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    protected static string $view = 'filament.pages.laporan-outbound';

    protected array $extraBodyAttributes = ['class' => 'wms-reports-screen'];

    public function getSubheading(): string
    {
        return 'Telusuri pengambilan barang dan periksa apakah barang sudah keluar gudang.';
    }

    public static function reportQuery(): Builder
    {
        return Pick::query()
            ->whereNotNull('picked_at')
            ->with(['outboundOrder.customer', 'cage', 'outboundLine.product']);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Riwayat pengambilan')
            ->emptyStateHeading('Tidak ada data sesuai pilihan')
            ->emptyStateDescription('Coba ubah pencarian atau filter laporan untuk melihat data lainnya.')
            ->emptyStateIcon('heroicon-o-document-magnifying-glass')
            ->searchPlaceholder('Cari di laporan')
            ->filtersFormWidth('2xl')
            ->filtersFormColumns(['default' => 1, 'sm' => 2])
            ->filtersTriggerAction(fn ($action) => $action->label('Filter laporan')->button()->color('gray'))
            ->query(fn () => static::reportQuery())
            ->columns([
                Tables\Columns\TextColumn::make('outboundOrder.no')
                    ->label('No. Outbound Order')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('outboundOrder.customer.nama')
                    ->label('Pelanggan')
                    ->wrap()
                    ->sortable(),
                Tables\Columns\TextColumn::make('outboundOrder.tujuan')
                    ->label('Tujuan'),
                Tables\Columns\TextColumn::make('outboundOrder.no_kendaraan')
                    ->label('No. Kendaraan'),
                Tables\Columns\TextColumn::make('cage.cage_id')
                    ->label('Cage Number')
                    ->fontFamily('mono')
                    ->searchable()
                    ->url(fn (Pick $record) => CageResource::getUrl('view', ['record' => $record->cage]))
                    ->openUrlInNewTab(),
                Tables\Columns\TextColumn::make('outboundLine.product.kode')
                    ->label('Produk'),
                Tables\Columns\TextColumn::make('dus_aktual')
                    ->label('Dus Keluar')
                    ->numeric()->alignEnd()
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('Total')),
                // Review 3 S3 -- 2 desimal eksplisit (lihat AppServiceProvider::boot()).
                Tables\Columns\TextColumn::make('net_kg_keluar')
                    ->label('Berat Keluar (kg)')
                    ->numeric(2)->alignEnd()
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('Total')),
                Tables\Columns\TextColumn::make('picked_at')
                    ->label('Tgl Pengambilan')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                Tables\Columns\IconColumn::make('gateout_at')
                    ->label('Sudah Keluar Gudang')
                    ->boolean(),
                Tables\Columns\TextColumn::make('alasan_override')
                    ->label('Override')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('customer_filter')
                    ->searchable()
                    ->label('Pelanggan')
                    ->options(fn () => Customer::pluck('nama', 'id'))
                    // Parameter closure WAJIB bernama $query (bukan $q) --
                    // Filament::evaluate() inject argumen closure filter
                    // berdasarkan NAMA parameter ('query'/'data'/'state'),
                    // bukan urutan atau tipe. Salah nama = $query jadi
                    // null/salah binding, filter diam-diam tidak jalan sama
                    // sekali (ketauan lewat test, bukan asumsi baca kode).
                    ->query(fn (Builder $query, array $data) => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $query, $customerId) => $query->whereHas(
                            'outboundOrder',
                            fn (Builder $query) => $query->where('customer_id', $customerId)
                        )
                    )),
                Tables\Filters\SelectFilter::make('product_filter')
                    ->searchable()
                    ->label('Produk')
                    ->options(fn () => Product::pluck('kode', 'id'))
                    ->query(fn (Builder $query, array $data) => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $query, $productId) => $query->whereHas(
                            'outboundLine',
                            fn (Builder $query) => $query->where('product_id', $productId)
                        )
                    )),
                Tables\Filters\SelectFilter::make('outbound_id')
                    ->searchable()
                    ->label('Outbound Order')
                    ->options(fn () => OutboundOrder::pluck('no', 'id')),
                Tables\Filters\Filter::make('picked_at')
                    ->form([
                        DatePicker::make('dari')->label('Tanggal Pengambilan Dari'),
                        DatePicker::make('sampai')->label('Tanggal Pengambilan Sampai'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['dari'] ?? null, fn (Builder $q, $date) => $q->whereDate('picked_at', '>=', $date))
                            ->when($data['sampai'] ?? null, fn (Builder $q, $date) => $q->whereDate('picked_at', '<=', $date));
                    }),
            ])
            ->headerActions([
                Tables\Actions\ExportAction::make()
                    ->label('Export Excel')
                    ->modalHeading('Export riwayat pengambilan')
                    ->modalDescription('Ekspor seluruh hasil pencarian dan filter, termasuk data pada halaman tabel lainnya. File tersedia melalui notifikasi setelah selesai diproses.')
                    ->modalSubmitActionLabel('Mulai export')
                    ->modalWidth('2xl')
                    ->stickyModalHeader()
                    ->stickyModalFooter()
                    ->exporter(PickExporter::class)
                    ->formats([ExportFormat::Xlsx]),
                Tables\Actions\Action::make('exportPdf')
                    ->label('Export PDF')
                    ->color('gray')
                    ->icon('heroicon-o-document-arrow-down')
                    ->action(function () {
                        if (($rows = $this->getBoundedPdfRows()) === null) {
                            return;
                        }

                        $pdf = Pdf::loadView('pdf.laporan-outbound', ['rows' => $rows])
                            ->setPaper('a4', 'landscape');

                        return response()->streamDownload(
                            fn () => print ($pdf->output()),
                            'laporan-outbound-'.now()->format('Ymd-His').'.pdf'
                        );
                    }),
            ])
            ->defaultSort('picked_at', 'desc');
    }
}
