<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\InteractsWithBoundedPdfExport;
use App\Filament\Concerns\InteractsWithReportLayout;
use App\Filament\Concerns\InteractsWithReportTable as InteractsWithTable;
use App\Filament\Exports\InvoiceExporter;
use App\Filament\Support\CompanyIdentityWarning;
use App\Models\Customer;
use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Laporan Piutang (bagian dari screen 17, prd.md §9.2 — "laporan piutang
 * sederhana, invoice belum lunas per customer") — Review 2 O7 (2026-09-07).
 * Sebelum ini SATU-SATUNYA tempat lihat piutang cuma widget kecil "Invoice
 * Belum Lunas Terlama" di Home (5 baris, snapshot) — tidak ada laporan
 * lengkap yang bisa difilter per customer & di-export.
 *
 * Definisi "belum lunas" SAMA PERSIS dengan AttentionWidget/D-5 (Review #1):
 * status invoice = 'terbit' (draft belum ditagihkan ke customer jadi belum
 * benar-benar piutang; lunas sudah dibayar) — bukan definisi baru.
 * "Umur piutang" = umur sejak `periode_akhir` (akhir periode billing),
 * proxy yang tersedia karena TIDAK ADA kolom due_date di skema `invoices`
 * (keputusan yang sama dipakai konsisten di seluruh app, lihat
 * InvoicingOverviewStatsWidget/AttentionWidget lama).
 */
class LaporanPiutang extends Page implements HasTable
{
    use InteractsWithBoundedPdfExport;
    use InteractsWithReportLayout;
    use InteractsWithTable;

    /**
     * Layar back office (prd.md §4) — Forklift Driver/Gate Security
     * dibatasi "HANYA" ke layar scan mereka, jadi tidak termasuk ini.
     */
    public function mount(): void
    {
        $this->reportPeriod = 'all';
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationGroup = 'Laporan';

    protected static ?string $navigationLabel = 'Piutang';

    protected static ?string $slug = 'receivables-report';

    protected static ?string $title = 'Laporan Piutang';

    /**
     * Review 2 Y13 (2026-09-07): tab ke-7 grup "Laporan" (lihat
     * LaporanStockByLocation yang jadi pintu masuk grup ini) — pola sama
     * persis 6 halaman Laporan lain, TIDAK didaftarkan sebagai item
     * sidebar sendiri.
     */
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    protected static string $view = 'filament.pages.laporan-piutang';

    protected array $extraBodyAttributes = ['class' => 'wms-reports-screen'];

    public function getSubheading(): string
    {
        return 'Pantau invoice yang sudah terbit dan prioritaskan tindak lanjut pembayaran.';
    }

    public static function reportQuery(): Builder
    {
        return Invoice::query()
            ->where('status', 'terbit')
            ->with('customer');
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
                Tables\Columns\TextColumn::make('no')
                    ->label('No. Invoice')
                    ->weight('bold')
                    ->searchable(),
                Tables\Columns\TextColumn::make('customer.nama')
                    ->label('Pelanggan')
                    ->wrap()
                    ->sortable()
                    ->searchable(),
                // Billing C9: invoice bulanan -- referensi tagihan & tanggal TERBIT
                // (akhir bulan tagihan; invoice lama = tanggal dibuat).
                Tables\Columns\TextColumn::make('billing_reference')
                    ->label('Referensi Tagihan')
                    ->placeholder('—')
                    ->searchable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('tanggal')
                    ->label('Tanggal Terbit')
                    ->state(fn (Invoice $record) => $record->tanggalTerbit())->date('d M Y')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderByRaw('COALESCE(tanggal, created_at) '.($direction === 'asc' ? 'asc' : 'desc'))),
                Tables\Columns\TextColumn::make('periode_awal')
                    ->label('Periode')
                    ->formatStateUsing(fn (Invoice $record) => $record->periode_awal->translatedFormat('d M Y').' – '.$record->periode_akhir->translatedFormat('d M Y')),
                Tables\Columns\TextColumn::make('total')
                    ->label('Total')
                    ->alignEnd()
                    ->weight('semibold')
                    ->numeric(0, ',', '.')->prefix('Rp ')
                    ->sortable(),
                Tables\Columns\TextColumn::make('umur_hari')
                    ->label('Umur Piutang (Hari)')
                    // Review 3 P2 (2026-09-08): dulu dihitung langsung dari
                    // periode_akhir tanpa guard sama sekali -- invoice yang
                    // periode_akhir-nya di masa depan (mis. digenerate pakai
                    // tanggal acuan yang dimajukan) tampil UMUR NEGATIF
                    // ("-22 hari"), laporan piutang dengan angka minus
                    // langsung dipertanyakan pemilik. Invoice::umurPiutangHari()
                    // TIDAK PERNAH negatif -- null kalau belum jatuh tempo
                    // sama sekali, ditangani eksplisit di sini.
                    ->state(fn (Invoice $record) => $record->umurPiutangHari())
                    ->badge()
                    ->formatStateUsing(fn (?int $state) => $state ?? 'Belum jatuh tempo')
                    ->color(fn (?int $state) => match (true) {
                        $state === null => 'gray',
                        $state > 90 => 'danger',
                        $state > 60 => 'warning',
                        default => 'gray',
                    })
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderByRaw('COALESCE(jatuh_tempo, periode_akhir) '.($direction === 'asc' ? 'desc' : 'asc'))),
                Tables\Columns\TextColumn::make('status')->label('Status Invoice')->badge()->formatStateUsing(fn ($state) => ucfirst($state))->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('metode')->label('Metode')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('jatuh_tempo')->label('Jatuh Tempo')->date('d/m/Y')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('subtotal')->label('Subtotal')->numeric(0, ',', '.')->prefix('Rp ')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('diskon')->label('Diskon')->numeric(0, ',', '.')->prefix('Rp ')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('ppn')->label('PPN')->numeric(0, ',', '.')->prefix('Rp ')->toggleable(isToggledHiddenByDefault: true),
            ]))
            ->filters([
                Tables\Filters\SelectFilter::make('customer_id')
                    ->placeholder('Semua pelanggan')
                    ->modifyFormFieldUsing(fn (Select $field) => $field
                        ->hiddenLabel()
                        ->extraInputAttributes(['aria-label' => $field->getLabel()]))
                    ->searchable()
                    ->label('Pelanggan')
                    ->options(fn () => Customer::pluck('nama', 'id')),
            ])
            ->headerActions([
                Tables\Actions\ExportAction::make()
                    ->label('Export Excel')
                    ->modalHeading('Export invoice belum lunas')
                    ->modalDescription('Ekspor seluruh hasil pencarian dan filter, termasuk data pada halaman tabel lainnya. File tersedia melalui notifikasi setelah selesai diproses.')
                    ->modalSubmitActionLabel('Mulai export')
                    ->modalWidth('2xl')
                    ->stickyModalHeader()
                    ->stickyModalFooter()
                    ->exporter(InvoiceExporter::class)
                    ->formats(fn (array $arguments): array => [($arguments['format'] ?? 'xlsx') === 'csv' ? ExportFormat::Csv : ExportFormat::Xlsx]),
                Tables\Actions\Action::make('exportPdf')
                    ->label('Export PDF')
                    ->color('gray')
                    ->icon('heroicon-o-document-arrow-down')
                    ->action(function () {
                        if (($rows = $this->getBoundedPdfRows()) === null) {
                            return;
                        }

                        $pdf = Pdf::loadView('pdf.laporan-piutang', ['rows' => $rows])
                            ->setPaper('a4', 'portrait');

                        return response()->streamDownload(
                            fn () => print ($pdf->output()),
                            'laporan-piutang-'.now()->format('Ymd-His').'.pdf'
                        );
                    }),
            ])
            ->actions([
                $this->reportAction('bukaInvoice', 'Buka rincian invoice', 'heroicon-o-document-text')
                    ->url(fn (Invoice $record) => RincianTagihan::getUrl(['invoice' => $record->id])),
                CompanyIdentityWarning::confirmBeforePrint(
                    $this->reportAction('lihatInvoice', 'Cetak invoice', 'heroicon-o-printer')
                        ->url(fn (Invoice $record) => route('invoices.print', $record))
                        ->openUrlInNewTab()
                ),
            ])
            // Piutang paling lama duluan -- yang paling perlu ditagih.
            ->defaultSort('periode_akhir', 'asc');
    }
}
