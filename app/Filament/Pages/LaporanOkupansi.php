<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\InteractsWithBoundedPdfExport;
use App\Filament\Concerns\InteractsWithReportLayout;
use App\Filament\Exports\LocationOccupancyExporter;
use App\Models\Location;
use App\Support\LocationCode;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Laporan Okupansi (screen 17, prd.md §5.5: "Lokasi terpakai vs kosong").
 * Slice Developer A saja (Master Lokasi & isinya) — bukan versi
 * Dashboard-nya (prd.md §5.5 baris "Dashboard": okupansi (%) juga muncul
 * di sana, tapi itu widget ringkasan terpisah, belum dibuat di sini).
 *
 * Satu baris = satu Location. "Terpakai" pakai definisi kanonik yang sama
 * dengan ScanPutaway/LocationSuggestionService (App\Models\Location::occupyingCages()),
 * supaya angkanya konsisten dengan yang menentukan lokasi penuh/tidak saat
 * putaway sungguhan — bukan hitungan terpisah yang bisa mencong.
 *
 * Lokasi blocked tetap ditampilkan (transparansi data), tapi TIDAK
 * dihitung ke ringkasan okupansi keseluruhan di atas tabel — sama seperti
 * LocationSuggestionService yang mengecualikan lokasi blocked dari saran,
 * lokasi blocked bukan storage yang benar-benar bisa dipakai.
 *
 * Review #1 D-6 (2026-08-31): kolom status tabel ini narik nilai mentah
 * kolom `status` (normal/blocked, sebelumnya aktif/nonaktif) — beda dari
 * Master Lokasi (LocationResource) yang sekarang menampilkan status
 * 3-state kosong/terisi/blocked hasil hitungan (lihat Location::occupancyStatus()).
 * Di laporan ini okupansi kosong/terisi sudah punya kolom numerik sendiri
 * (Kosong, Okupansi %), jadi kolom status di sini cukup tetap jadi
 * penanda blocked/tidak, tidak didobel dengan badge 3-state yang sama.
 */
class LaporanOkupansi extends Page implements HasTable
{
    use InteractsWithBoundedPdfExport;
    use InteractsWithReportLayout;
    use InteractsWithTable;

    /**
     * Layar back office (prd.md §4) — Forklift Driver/Gate Security
     * dibatasi "HANYA" ke layar scan mereka, jadi tidak termasuk ini.
     * Sama seperti LaporanStockByLocation/LaporanAgingStock (feature-role-access,
     * merged ke main setelah page ini pertama ditulis di branch terpisah —
     * disamakan di sini supaya tidak jadi satu-satunya Laporan yang lolos
     * tanpa gate role).
     */
    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    protected static ?string $navigationIcon = 'heroicon-o-squares-2x2';

    protected static ?string $navigationGroup = 'Laporan';

    protected static ?string $navigationLabel = 'Okupansi';

    // Review #1 3.6: URL Inggris, teks layar Indonesia.
    protected static ?string $slug = 'occupancy-report';

    protected static ?string $title = 'Laporan Okupansi';

    // Review 2 Y13 (2026-09-07): digabung ke satu menu sidebar "Laporan"
    // (lihat LaporanStockByLocation) + navigasi tab -- komentar lengkap
    // di LaporanAgingStock.php.
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    protected static string $view = 'filament.pages.laporan-okupansi';

    protected array $extraBodyAttributes = ['class' => 'wms-reports-screen'];

    public function getSubheading(): string
    {
        return 'Tinjau pemakaian kapasitas dan ketersediaan lokasi penyimpanan.';
    }

    public static function reportQuery(): Builder
    {
        return Location::query()->withCount(['occupyingCages']);
    }

    /** Summary follows the full filtered table; blocked and unlimited rules match the dashboard. */
    public function getOccupancySummary(): array
    {
        $locations = (clone $this->getFilteredTableQuery())->where('status', '!=', 'blocked')->get();
        $bounded = $locations->filter(fn (Location $location) => ! $location->isUnlimited());
        $capacity = $bounded->sum('kapasitas');

        return [
            'total' => $locations->count(),
            'kosong' => $locations->where('occupying_cages_count', 0)->count(),
            'penuh' => $locations->filter(fn (Location $location) => $location->isFull($location->occupying_cages_count))->count(),
            'sebagian' => $locations->filter(fn (Location $location) => $location->occupying_cages_count > 0 && ! $location->isFull($location->occupying_cages_count))->count(),
            'persen' => $capacity > 0 ? round($bounded->sum('occupying_cages_count') / $capacity * 100, 1) : 0.0,
        ];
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
                Tables\Columns\TextColumn::make('kode')->formatStateUsing(fn (?string $state) => LocationCode::html($state))->label('Kode Lokasi')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('chamber')->label('Chamber')->sortable(),
                Tables\Columns\TextColumn::make('baris')->label('Baris'),
                Tables\Columns\TextColumn::make('kolom')->label('Kolom')->placeholder('Belum dipetakan'),
                Tables\Columns\TextColumn::make('status')
                    ->label('Status Lokasi')
                    ->formatStateUsing(fn (string $state) => $state === 'blocked' ? 'Tidak Dapat Digunakan' : 'Dapat Digunakan')
                    ->badge()
                    ->color(fn (string $state) => $state === 'blocked' ? 'danger' : 'success'),
                Tables\Columns\TextColumn::make('kapasitas')->label('Kapasitas')->numeric()->alignEnd()->placeholder('Tidak dibatasi')->sortable(),
                Tables\Columns\TextColumn::make('occupying_cages_count')->label('Terpakai')->numeric()->alignEnd()->sortable(),
                Tables\Columns\TextColumn::make('kosong')
                    ->label('Kosong')
                    ->state(fn (Location $record) => $record->sisaKapasitas($record->occupying_cages_count) ?? 'Tidak dibatasi')
                    ->numeric()->alignEnd(),
                Tables\Columns\TextColumn::make('okupansi_persen')
                    ->label('Okupansi')
                    ->state(fn (Location $record) => ($p = $record->persenOkupansi($record->occupying_cages_count)) !== null ? $p.'%' : '-')
                    ->badge()
                    ->color(fn (Location $record) => match (true) {
                        $record->isUnlimited() => 'gray',
                        $record->isFull($record->occupying_cages_count) => 'danger',
                        $record->occupying_cages_count > 0 => 'warning',
                        default => 'success',
                    }),
            ]))
            ->filters([
                Tables\Filters\SelectFilter::make('chamber')
                    ->placeholder('Semua kamar')
                    ->modifyFormFieldUsing(fn (Select $field) => $field
                        ->hiddenLabel()
                        ->extraInputAttributes(['aria-label' => $field->getLabel()]))
                    ->label('Chamber')
                    ->options(fn () => Location::query()->distinct()->pluck('chamber', 'chamber')->sortKeys(SORT_NATURAL)),
                Tables\Filters\SelectFilter::make('status')
                    ->placeholder('Semua status')
                    ->modifyFormFieldUsing(fn (Select $field) => $field
                        ->hiddenLabel()
                        ->extraInputAttributes(['aria-label' => $field->getLabel()]))
                    ->label('Status Lokasi')
                    ->options([
                        'normal' => 'Dapat Digunakan',
                        'blocked' => 'Tidak Dapat Digunakan',
                    ]),
            ])
            ->headerActions([
                Tables\Actions\ExportAction::make()
                    ->label('Export Excel')
                    ->modalHeading('Export kapasitas lokasi')
                    ->modalDescription('Ekspor seluruh hasil pencarian dan filter, termasuk data pada halaman tabel lainnya. File tersedia melalui notifikasi setelah selesai diproses.')
                    ->modalSubmitActionLabel('Mulai export')
                    ->modalWidth('2xl')
                    ->stickyModalHeader()
                    ->stickyModalFooter()
                    ->exporter(LocationOccupancyExporter::class)
                    ->formats(fn (array $arguments): array => [($arguments['format'] ?? 'xlsx') === 'csv' ? ExportFormat::Csv : ExportFormat::Xlsx]),
                Tables\Actions\Action::make('exportPdf')
                    ->label('Export PDF')
                    ->color('gray')
                    ->icon('heroicon-o-document-arrow-down')
                    ->action(function () {
                        if (($rows = $this->getBoundedPdfRows()) === null) {
                            return;
                        }

                        $pdf = Pdf::loadView('pdf.laporan-okupansi', [
                            'rows' => $rows,
                            'summary' => $this->getOccupancySummary(),
                        ])->setPaper('a4', 'portrait');

                        return response()->streamDownload(
                            fn () => print ($pdf->output()),
                            'laporan-okupansi-'.now()->format('Ymd-His').'.pdf'
                        );
                    }),
            ])
            ->actions([
                $this->reportAction('lihatPeta', 'Lihat peta lokasi', 'heroicon-o-map')
                    ->url(fn (Location $record) => RoomMap::getUrl(['location' => $record->id])),
            ])
            ->defaultSort('chamber');
    }
}
