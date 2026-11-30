<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\InteractsWithBoundedPdfExport;
use App\Filament\Concerns\InteractsWithReportLayout;
use App\Filament\Concerns\InteractsWithReportTable as InteractsWithTable;
use App\Filament\Exports\PickExporter;
use App\Filament\Support\CompanyIdentityWarning;
use App\Models\Customer;
use App\Models\OutboundOrder;
use App\Models\Pick;
use App\Models\Product;
use App\UserRole;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

/**
 * Laporan Outbound (bagian screen 17, prd.md §5.5: "Outbound | Per periode
 * / per order"). Slice Developer B -- satu baris = satu pick (event
 * pengambilan cage), bukan satu baris per Outbound Order, lihat komentar
 * App\Filament\Exports\PickExporter untuk alasannya.
 *
 * Hanya barang yang sudah dikonfirmasi keluar (gateout_at) dihitung.
 * Pengambilan/timbang sisa yang belum dimuat tetap menjadi tugas pending.
 */
class LaporanOutbound extends Page implements HasTable
{
    use InteractsWithBoundedPdfExport;
    use InteractsWithReportLayout {
        reportColumnWidth as private standardReportColumnWidth;
    }
    use InteractsWithTable {
        getTableColumnToggleFormSchema as private standardColumnToggleSchema;
    }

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

    protected array $extraBodyAttributes = ['class' => 'wms-reports-screen wms-outbound-report'];

    public function getSubheading(): string
    {
        return 'Telusuri barang yang sudah dikonfirmasi keluar gudang berdasarkan waktu keluar.';
    }

    public static function reportQuery(): Builder
    {
        return Pick::exited()
            ->when(static::showsFifoNotes(), fn (Builder $query) => $query->with('quickFifoNote'))
            ->with(['outboundOrder.customer', 'cage.cageAsset', 'cage.product', 'cage.customer', 'cage.location', 'cage.palletType', 'cage.pricingType', 'cage.inboundOrder', 'outboundLine.product', 'pickedBy', 'gateoutBy']);
    }

    protected static function showsFifoNotes(): bool
    {
        return auth()->user()?->role === UserRole::SUPERVISOR;
    }

    protected function reportColumnWidth(string $name): int
    {
        if (! static::showsFifoNotes()) {
            return $this->standardReportColumnWidth($name);
        }

        return match ($name) {
            'outboundOrder.no' => 144,
            'outboundOrder.customer.nama' => 148,
            'outboundLine.product.kode' => 104,
            'cage.cage_id', 'fifo_comparison' => 116,
            'fifo_note' => 66,
            'fifo_arrival', 'fifo_expiry' => 208,
            default => $this->standardReportColumnWidth($name),
        };
    }

    protected function getTableColumnToggleFormSchema(): array
    {
        $schema = $this->standardColumnToggleSchema();
        foreach ($schema as $checkbox) {
            if ($checkbox->getName() === 'fifo_comparison') {
                $checkbox->label('Perbandingan FIFO');

                // Add the new default to existing preferences without resetting other columns.
                $key = $this->getTableColumnToggleFormStateSessionKey().'.fifo_comparison';
                if (! session()->has($key)) {
                    session()->put($key, true);
                }
            }
        }

        return $schema;
    }

    protected function fifoColumns(): array
    {
        $columns = [
            Tables\Columns\TextColumn::make('fifo_note')
                ->label('FIFO')->badge()->color('gray')->placeholder('—')
                ->state(fn (Pick $record) => $record->quickFifoNote ? 'FIFO' : null)
                ->extraAttributes(fn (Pick $record) => $record->quickFifoNote ? ['aria-label' => 'Ada cage lebih lama'] : []),
            Tables\Columns\TextColumn::make('fifo_comparison')
                ->label('Cage lebih lama')->fontFamily('mono')->weight('bold')->color('primary')->placeholder('—')
                ->extraAttributes(['class' => 'kent-report-cage-code'])
                ->state(fn (Pick $record) => $record->quickFifoNote?->metadata['older_cage'] ?? null)
                ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('quickFifoNote',
                    fn (Builder $note) => $note->whereLike('metadata->older_cage', '%'.$search.'%')
                        ->orWhereLike('metadata->selected_cage', '%'.$search.'%'))),
        ];

        foreach (['arrival' => 'Masuk', 'expiry' => 'Kedaluwarsa'] as $key => $label) {
            $columns[] = Tables\Columns\TextColumn::make('fifo_'.$key)
                ->label(new HtmlString($label.'<small class="block font-normal">Keluar / lebih lama</small>'))
                ->hidden(fn (): bool => $this->isTableColumnToggledHidden('fifo_comparison'))
                ->placeholder('—')
                ->state(function (Pick $record) use ($key): ?string {
                    $note = $record->quickFifoNote;
                    if (! $note) {
                        return null;
                    }
                    $format = static fn (?string $date): string => $date ? Carbon::parse($date)->translatedFormat('d M Y') : '—';

                    return $format($note->metadata['selected_'.$key] ?? null).' / '.$format($note->metadata['older_'.$key] ?? null);
                })
                // The complete years remain available in the report's standard cell title.
                ->formatStateUsing(fn (string $state, Pick $record): string => str_replace(' '.$record->gateout_at->year, '', $state));
        }

        return $columns;
    }

    public function table(Table $table): Table
    {
        $showFifo = static::showsFifoNotes();
        $canPrintDeliveryNote = static fn (Pick $pick): bool => $pick->outboundOrder
            && ! $pick->outboundOrder->isQuickLoadOpen()
            && (! $pick->outboundOrder->dock_finalization || $pick->gateout_at);

        return $this->reportTable($table)
            ->heading(null)
            ->emptyStateHeading('Tidak ada data sesuai pilihan')
            ->emptyStateDescription('Coba ubah pencarian atau filter laporan untuk melihat data lainnya.')
            ->emptyStateIcon('heroicon-o-document-magnifying-glass')
            ->searchPlaceholder('Cari di laporan')
            ->inlineFilters()
            ->query(fn () => $this->reportPeriodQuery(static::reportQuery()))
            ->columns($this->reportCageColumns([
                Tables\Columns\TextColumn::make('outboundOrder.no')
                    ->label('No. Outbound Order')
                    ->weight('bold')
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
                    ->state(fn (Pick $record) => $showFifo
                        ? ($record->quickFifoNote?->metadata['selected_cage'] ?? $record->cage?->cage_id)
                        : $record->cage?->cage_id)
                    ->weight('bold')
                    ->color('primary')
                    ->extraAttributes(['class' => 'kent-report-cage-code'])
                    ->fontFamily('mono')
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('cage.cageAsset', fn (Builder $q) => $q->whereRaw('LOWER(kode) LIKE ?', ['%'.mb_strtolower($search).'%']))),
                ...($showFifo ? $this->fifoColumns() : []),
                Tables\Columns\TextColumn::make('outboundLine.product.kode')
                    ->label('Produk'),
                Tables\Columns\TextColumn::make('outboundLine.product.deskripsi')->label('Deskripsi')->wrap(),
                Tables\Columns\TextColumn::make('outboundLine.uom')->label('Satuan Permintaan'),
                Tables\Columns\TextColumn::make('outboundOrder.status')->label('Status Order')->badge(),
                Tables\Columns\TextColumn::make('dus_aktual')
                    ->label('Dus Keluar')
                    ->numeric()->alignEnd(),
                // Review 3 S3 -- 2 desimal eksplisit (lihat AppServiceProvider::boot()).
                Tables\Columns\TextColumn::make('net_kg_keluar')
                    ->label('Berat Keluar (kg)')
                    ->numeric(2)->alignEnd(),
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
                Tables\Columns\TextColumn::make('pickedBy.name')->label('Petugas Pengambilan'),
                Tables\Columns\TextColumn::make('gateout_time')->label('Waktu Keluar Gudang')->state(fn (Pick $record) => $record->gateout_at)->dateTime('d/m/Y H:i'),
                Tables\Columns\TextColumn::make('gateoutBy.name')->label('Petugas Pencatatan Keluar'),
                Tables\Columns\TextColumn::make('gateout_reason')->label('Alasan Koreksi Waktu Keluar')->wrap(),
            ], 'cage'))
            ->filters([
                Tables\Filters\SelectFilter::make('customer_filter')
                    ->placeholder($showFifo ? 'Pelanggan' : 'Semua pelanggan')
                    ->modifyFormFieldUsing(fn (Select $field) => $field
                        ->hiddenLabel()
                        ->extraInputAttributes(['aria-label' => $field->getLabel()]))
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
                    ->placeholder($showFifo ? 'Produk' : 'Semua produk')
                    ->modifyFormFieldUsing(fn (Select $field) => $field
                        ->hiddenLabel()
                        ->extraInputAttributes(['aria-label' => $field->getLabel()]))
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
                Tables\Filters\SelectFilter::make('no_kendaraan')
                    ->placeholder($showFifo ? 'Kendaraan' : 'Semua kendaraan')
                    ->modifyFormFieldUsing(fn (Select $field) => $field
                        ->hiddenLabel()
                        ->extraInputAttributes(['aria-label' => $field->getLabel()]))
                    ->searchable()
                    ->label('No. Kendaraan')
                    ->options(fn () => OutboundOrder::query()->whereNotNull('no_kendaraan')->where('no_kendaraan', '!=', '')->distinct()->orderBy('no_kendaraan')->pluck('no_kendaraan', 'no_kendaraan'))
                    ->query(fn (Builder $query, array $data) => $query->when(
                        filled($data['value'] ?? null),
                        fn (Builder $query) => $query->whereHas('outboundOrder', fn (Builder $order) => $order->where('no_kendaraan', $data['value']))
                    )),
                Tables\Filters\Filter::make('picked_at')
                    ->form([
                        DatePicker::make('dari')->label('Tanggal Keluar Dari'),
                        DatePicker::make('sampai')->label('Tanggal Keluar Sampai'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['dari'] ?? null, fn (Builder $q, $date) => $q->whereDate('gateout_at', '>=', $date))
                            ->when($data['sampai'] ?? null, fn (Builder $q, $date) => $q->whereDate('gateout_at', '<=', $date));
                    }),
                ...($showFifo ? [
                    Tables\Filters\SelectFilter::make('fifo_note')
                        ->label('Catatan FIFO')->placeholder('Catatan FIFO')
                        ->options(['older' => 'Ada cage lebih lama'])
                        ->modifyFormFieldUsing(fn (Select $field) => $field->hiddenLabel()
                            ->extraInputAttributes(['aria-label' => 'Filter catatan FIFO']))
                        ->query(fn (Builder $query, array $data) => $query->when(
                            ($data['value'] ?? null) === 'older',
                            fn (Builder $query) => $query->whereHas('quickFifoNote')
                        )),
                ] : []),
            ])
            ->headerActions([
                Tables\Actions\ExportAction::make()
                    ->label('Export Excel')
                    ->modalHeading('Export barang keluar')
                    ->modalDescription('Ekspor seluruh hasil pencarian dan filter, termasuk data pada halaman tabel lainnya. File tersedia melalui notifikasi setelah selesai diproses.')
                    ->modalSubmitActionLabel('Mulai export')
                    ->modalWidth('2xl')
                    ->stickyModalHeader()
                    ->stickyModalFooter()
                    ->exporter(PickExporter::class)
                    ->formats(fn (array $arguments): array => [($arguments['format'] ?? 'xlsx') === 'csv' ? ExportFormat::Csv : ExportFormat::Xlsx]),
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
            ->actions([
                CompanyIdentityWarning::confirmBeforePrint(
                    $this->reportAction('suratJalan', 'Cetak surat jalan', 'heroicon-o-printer')
                        ->disabled(fn (Pick $record) => ! $canPrintDeliveryNote($record))
                        ->url(fn (Pick $record) => $canPrintDeliveryNote($record)
                            ? route('outbound-orders.delivery-note', $record->outboundOrder) : null)
                        ->openUrlInNewTab()
                ),
                $this->reportAction('bukaOrder', 'Buka order outbound', 'heroicon-o-arrow-top-right-on-square')
                    ->disabled(fn (Pick $record) => ! $record->outboundOrder)
                    ->url(fn (Pick $record) => $record->outboundOrder ? OutboundWork::getUrl(['order' => $record->outbound_id]) : null),
            ])
            ->defaultSort('gateout_at', 'desc');
    }
}
