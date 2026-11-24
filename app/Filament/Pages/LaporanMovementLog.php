<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\InteractsWithBoundedPdfExport;
use App\Filament\Concerns\InteractsWithReportLayout;
use App\Filament\Concerns\InteractsWithReportTable as InteractsWithTable;
use App\Filament\Exports\StockMovementExporter;
use App\Models\Cage;
use App\Models\CageLocationMovement;
use App\Models\Customer;
use App\Models\Product;
use App\Models\StockMovement;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;

/**
 * Kartu Stock / Movement Log (screen 17, prd.md §5.5: "Riwayat tiap cage:
 * masuk, pindah, keluar").
 *
 * **Keputusan diambil (2026-08-26) oleh pemilik proyek**: dokumen aturan
 * proyek sendiri kontradiksi soal siapa pemegang layar ini —
 * `AGENTS-developer-A.md` §2 bilang "jangan sentuh" tapi §3 di file yang
 * sama bilang "dipegang A"; `AGENTS-developer-B.md` §2 juga mengklaim.
 * User diminta memutuskan langsung (bukan diasumsikan sepihak, lihat
 * PROGRESS.md), dan memilih Developer A yang membangun. Lihat catatan
 * "Kontradiksi di dokumen" di PROGRESS.md untuk riwayat lengkap keputusan
 * ini.
 *
 * Isi laporan murni dari `stock_movements` (`App\Models\StockMovement`),
 * ditulis DUA sisi (`tipe=IN` oleh Penimbangan/Developer A, `tipe=OUT`
 * oleh PartialPickService/Developer B) — halaman ini cuma membaca, tidak
 * menyentuh proses apa pun yang menulis ke tabel itu.
 *
 * Perpindahan lokasi disimpan terpisah di cage_location_movements. Saat
 * satu siklus cage dipilih, riwayat lokasi ditampilkan di bawah tabel dengan
 * petugas, waktu, alasan, dan pagination; saldo stok tidak ditulis ulang.
 */
class LaporanMovementLog extends Page implements HasTable
{
    use InteractsWithBoundedPdfExport;
    use InteractsWithReportLayout;
    use InteractsWithTable;

    public function mount(): void
    {
        if ($cage = request()->integer('cage')) {
            $this->tableFilters['cage_id'] = ['value' => $cage];
            $this->reportPeriod = 'all';
        }
    }

    #[Computed]
    public function locationMoves(): ?LengthAwarePaginator
    {
        $cageId = $this->tableFilters['cage_id']['value'] ?? null;
        if (! $cageId) {
            return null;
        }

        $query = CageLocationMovement::where('cage_id', $cageId)->with(['fromLocation', 'toLocation', 'user'])->latest('id');
        $total = (clone $query)->count();
        $page = min(max(1, $this->getPage('movesPage')), max(1, (int) ceil($total / 10)));
        if ($page !== $this->getPage('movesPage')) {
            $this->setPage($page, 'movesPage');
        }

        return $query->paginate(10, ['*'], 'movesPage', $page, $total);
    }

    public function updatedTableFilters(): void
    {
        $this->resetPage('movesPage');
        unset($this->locationMoves);
        $this->handleTableFilterUpdates();
    }

    /** Search on demand, with stable cycle IDs and a bounded result set. */
    protected function cageCycleOptions(string $search): array
    {
        return Cage::query()->with(['cageAsset', 'inboundOrder'])
            ->where(function (Builder $query) use ($search): void {
                $query->whereHas('cageAsset', fn (Builder $q) => $q->whereRaw('LOWER(kode) LIKE ?', ['%'.mb_strtolower($search).'%']))
                    ->orWhereHas('inboundOrder', fn (Builder $q) => $q->whereRaw('LOWER(no) LIKE ?', ['%'.mb_strtolower($search).'%']));
                if (ctype_digit($search)) {
                    $query->orWhere('cages.id', (int) $search);
                }
            })->latest('id')->limit(50)->get()
            ->mapWithKeys(fn (Cage $cage) => [$cage->id => $this->cageCycleLabel($cage)])->all();
    }

    protected function cageCycleLabel(?Cage $cage): ?string
    {
        return $cage ? $cage->cage_id.' · Siklus #'.$cage->id.' · '.($cage->inboundOrder?->no ?? 'Tanpa inbound').' · '.($cage->tgl_masuk?->translatedFormat('d M Y') ?? 'Tanpa tanggal') : null;
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    protected static ?string $navigationIcon = 'heroicon-o-queue-list';

    protected static ?string $navigationGroup = 'Laporan';

    protected static ?string $navigationLabel = 'Movement Log';

    // Review #1 3.6: URL Inggris, teks layar Indonesia.
    protected static ?string $slug = 'movement-log';

    protected static ?string $title = 'Kartu Stock / Movement Log';

    // Review 2 Y13 (2026-09-07): digabung ke satu menu sidebar "Laporan"
    // (lihat LaporanStockByLocation) + navigasi tab -- komentar lengkap
    // di LaporanAgingStock.php.
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    protected static string $view = 'filament.pages.laporan-movement-log';

    protected array $extraBodyAttributes = ['class' => 'wms-reports-screen'];

    public function getSubheading(): string
    {
        return 'Telusuri stok masuk dan keluar beserta pengguna serta dokumen referensinya.';
    }

    /** @var array<int, ?string>|null Lazy, diisi referenceLabelCache() di bawah. */
    protected ?array $referenceLabelCache = null;

    public static function reportQuery(): Builder
    {
        return StockMovement::query()->with(['cage.product', 'cage.customer', 'cage.cageAsset', 'user', 'inboundReference', 'pickReference.outboundOrder']);
    }

    /**
     * N+1 fix (2026-09-08) -- lihat catatan lengkap di
     * StockMovement::preloadReferenceLabels(). Dipanggil dari closure
     * kolom "referensi" di bawah -- baris PERTAMA yang dirender
     * batch-resolve SEMUA label sekaligus dari seluruh baris tabel yang
     * lagi ditampilkan (2 query total), baris-baris berikutnya tinggal
     * baca cache yang sama (`??=`), tidak query ulang.
     *
     * `$this->getTableRecords()` dipanggil NORMAL, BUKAN `parent::` --
     * method itu asalnya dari trait `InteractsWithTable` (lewat
     * `HasRecords`) yang sudah menyatu jadi method milik CLASS INI
     * SENDIRI begitu trait dipakai, bukan method yang diwariskan dari
     * parent class `Page` manapun (`parent::getTableRecords()` sempat
     * dicoba lebih dulu -- gagal total, PHP tidak nemu method itu di
     * rantai parent class sungguhan, jatuh ke `__call()` Livewire yang
     * error "method does not exist", ketauan pas jalanin test). Filament
     * sendiri sudah nge-cache `getTableRecords()` via `$cachedTableRecords`
     * (lihat `HasRecords::getTableRecords()`), jadi panggilan berulang
     * ke situ pun aman dari sisi query juga.
     */
    protected function referenceLabelCache(): array
    {
        return $this->referenceLabelCache ??= StockMovement::preloadReferenceLabels(
            match (true) {
                ($records = $this->getTableRecords()) instanceof Paginator,
                $records instanceof CursorPaginator => $records->items(),
                default => $records,
            }
        );
    }

    protected function referenceUrl(StockMovement $record): ?string
    {
        if (str_contains((string) $record->ref_type, 'InboundOrder') && $record->inboundReference) {
            return InboundWork::getUrl(['order' => $record->inboundReference->id]);
        }
        if ($record->ref_type === 'pick' && $record->pickReference?->outboundOrder) {
            return OutboundWork::getUrl(['order' => $record->pickReference->outbound_id]);
        }

        return null;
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
                Tables\Columns\TextColumn::make('tanggal')->label('Tanggal')->date('d/m/Y')->sortable(),
                Tables\Columns\TextColumn::make('cage.cage_id')->label('Cage Number')->fontFamily('mono')
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('cage.cageAsset', fn (Builder $q) => $q->where('kode', 'like', "%{$search}%"))),
                Tables\Columns\TextColumn::make('cage.customer.nama')->label('Pelanggan')->sortable(),
                Tables\Columns\TextColumn::make('cage.product.kode')->label('Produk'),
                Tables\Columns\TextColumn::make('cage.product.deskripsi')->label('Deskripsi')->wrap(),
                Tables\Columns\TextColumn::make('cage.id')->label('Siklus Isi')->numeric(),
                Tables\Columns\TextColumn::make('cage.lot_no')->label('Nomor Lot'),
                Tables\Columns\TextColumn::make('cage.product.uom')->label('Satuan Produk'),
                Tables\Columns\TextColumn::make('tipe')
                    ->label('Tipe')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'IN' => 'Masuk',
                        'OUT' => 'Keluar',
                        default => $state,
                    })
                    ->color(fn (string $state) => match ($state) {
                        'IN' => 'success',
                        'OUT' => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('dus')->label('Jumlah Dus')->numeric()->alignEnd(),
                // Review 3 S3 (2026-09-08): reviewer eksternal lihat kolom
                // ini menampilkan "195,5" -- 2 desimal eksplisit (lihat
                // AppServiceProvider::boot() untuk fix pemisah desimal koma
                // vs titik-nya).
                Tables\Columns\TextColumn::make('net_kg')->label('Berat (kg)')->numeric(2)->alignEnd(),
                Tables\Columns\TextColumn::make('user.name')->label('User')->placeholder('—'),
                Tables\Columns\TextColumn::make('referensi')
                    ->label('Referensi')
                    // Baca dari cache batch (lihat getTableRecords() di atas)
                    // -- fallback ke referenceLabel() individual kalau id-nya
                    // entah kenapa tidak ada di cache (jaga-jaga, seharusnya
                    // tidak pernah kejadian karena cache diisi dari baris yang
                    // sama persis yang lagi dirender).
                    ->state(fn (StockMovement $record) => $this->referenceLabelCache()[$record->id] ?? $record->referenceLabel() ?? '-'),
            ]))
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
                        fn (Builder $query, $customerId) => $query->whereHas(
                            'cage',
                            fn (Builder $query) => $query->where('customer_id', $customerId)
                        )
                    )),
                Tables\Filters\SelectFilter::make('product')
                    ->placeholder('Semua produk')
                    ->modifyFormFieldUsing(fn (Select $field) => $field
                        ->hiddenLabel()
                        ->extraInputAttributes(['aria-label' => $field->getLabel()]))
                    ->searchable()
                    ->label('Produk')
                    ->options(fn () => Product::pluck('kode', 'id'))
                    ->query(fn (Builder $query, array $data) => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $query, $productId) => $query->whereHas(
                            'cage',
                            fn (Builder $query) => $query->where('product_id', $productId)
                        )
                    )),
                Tables\Filters\SelectFilter::make('cage_id')
                    ->placeholder('Semua cage')
                    ->searchable()
                    ->label('Cage')
                    ->modifyFormFieldUsing(fn (Select $field) => $field
                        ->hiddenLabel()
                        ->extraInputAttributes(['aria-label' => $field->getLabel()])
                        ->searchPrompt('Cari kode cage, nomor inbound, atau ID siklus')
                        ->getSearchResultsUsing(fn (string $search): array => $this->cageCycleOptions($search))
                        ->getOptionLabelUsing(fn ($value): ?string => $this->cageCycleLabel(Cage::with(['cageAsset', 'inboundOrder'])->find($value)))),
                Tables\Filters\SelectFilter::make('tipe')
                    ->placeholder('Semua tipe')
                    ->modifyFormFieldUsing(fn (Select $field) => $field
                        ->hiddenLabel()
                        ->extraInputAttributes(['aria-label' => $field->getLabel()]))
                    ->label('Tipe')
                    ->options([
                        'IN' => 'Masuk',
                        'OUT' => 'Keluar',
                    ]),
                Tables\Filters\Filter::make('tanggal')
                    ->form([
                        DatePicker::make('dari')->label('Tanggal Dari'),
                        DatePicker::make('sampai')->label('Tanggal Sampai'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['dari'] ?? null, fn (Builder $q, $date) => $q->where('tanggal', '>=', $date))
                            ->when($data['sampai'] ?? null, fn (Builder $q, $date) => $q->where('tanggal', '<', Carbon::parse($date)->addDay()->toDateString()));
                    }),
            ])
            ->headerActions([
                Tables\Actions\ExportAction::make()
                    ->label('Export Excel')
                    ->modalHeading('Export riwayat pergerakan')
                    ->modalDescription('Ekspor seluruh hasil pencarian dan filter, termasuk data pada halaman tabel lainnya. File tersedia melalui notifikasi setelah selesai diproses.')
                    ->modalSubmitActionLabel('Mulai export')
                    ->modalWidth('2xl')
                    ->stickyModalHeader()
                    ->stickyModalFooter()
                    ->exporter(StockMovementExporter::class)
                    ->formats(fn (array $arguments): array => [($arguments['format'] ?? 'xlsx') === 'csv' ? ExportFormat::Csv : ExportFormat::Xlsx]),
                Tables\Actions\Action::make('exportPdf')
                    ->label('Export PDF')
                    ->color('gray')
                    ->icon('heroicon-o-document-arrow-down')
                    ->action(function () {
                        if (($rows = $this->getBoundedPdfRows()) === null) {
                            return;
                        }

                        $pdf = Pdf::loadView('pdf.laporan-movement-log', ['rows' => $rows])
                            ->setPaper('a4', 'landscape');

                        return response()->streamDownload(
                            fn () => print ($pdf->output()),
                            'laporan-movement-log-'.now()->format('Ymd-His').'.pdf'
                        );
                    }),
            ])
            ->actions([
                $this->reportAction('bukaReferensi', 'Buka referensi transaksi', 'heroicon-o-arrow-top-right-on-square')
                    ->disabled(fn (StockMovement $record) => $this->referenceUrl($record) === null)
                    ->url(fn (StockMovement $record) => $this->referenceUrl($record)),
            ])
            ->defaultSort('tanggal', 'desc');
    }
}
