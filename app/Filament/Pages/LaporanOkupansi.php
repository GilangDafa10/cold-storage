<?php

namespace App\Filament\Pages;

use App\Filament\Exports\LocationOccupancyExporter;
use App\Models\Location;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions\Exports\Enums\ExportFormat;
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
 * Lokasi nonaktif tetap ditampilkan (transparansi data), tapi TIDAK
 * dihitung ke ringkasan okupansi keseluruhan di atas tabel — sama seperti
 * LocationSuggestionService yang cuma menyarankan lokasi status=aktif,
 * lokasi nonaktif bukan storage yang benar-benar bisa dipakai.
 */
class LaporanOkupansi extends Page implements HasTable
{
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

    protected static ?string $title = 'Laporan Okupansi';

    protected static string $view = 'filament.pages.laporan-okupansi';

    public static function reportQuery(): Builder
    {
        return Location::query()->withCount(['occupyingCages']);
    }

    /**
     * Ringkasan di atas tabel — cuma lokasi aktif yang dihitung (lihat
     * catatan class di atas).
     *
     * @return array{total: int, kosong: int, sebagian: int, penuh: int, persen: float}
     */
    public function getOccupancySummary(): array
    {
        $locations = static::reportQuery()->where('status', 'aktif')->get();

        $totalKapasitas = $locations->sum('kapasitas');
        $totalTerpakai = $locations->sum('occupying_cages_count');

        return [
            'total' => $locations->count(),
            'kosong' => $locations->where('occupying_cages_count', 0)->count(),
            'penuh' => $locations->filter(fn (Location $l) => $l->occupying_cages_count >= $l->kapasitas)->count(),
            'sebagian' => $locations->filter(fn (Location $l) => $l->occupying_cages_count > 0 && $l->occupying_cages_count < $l->kapasitas)->count(),
            'persen' => $totalKapasitas > 0 ? round(($totalTerpakai / $totalKapasitas) * 100, 1) : 0.0,
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => static::reportQuery())
            ->columns([
                Tables\Columns\TextColumn::make('kode')->label('Kode Lokasi')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('chamber')->label('Chamber')->sortable(),
                Tables\Columns\TextColumn::make('baris')->label('Baris'),
                Tables\Columns\TextColumn::make('level')->label('Level'),
                Tables\Columns\TextColumn::make('status')
                    ->label('Status Lokasi')
                    ->badge()
                    ->color(fn (string $state) => $state === 'aktif' ? 'success' : 'gray'),
                Tables\Columns\TextColumn::make('kapasitas')->label('Kapasitas')->numeric()->sortable()
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('Total')),
                Tables\Columns\TextColumn::make('occupying_cages_count')->label('Terpakai')->numeric()->sortable()
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('Total')),
                Tables\Columns\TextColumn::make('kosong')
                    ->label('Kosong')
                    ->state(fn (Location $record) => max(0, $record->kapasitas - $record->occupying_cages_count))
                    ->numeric(),
                Tables\Columns\TextColumn::make('okupansi_persen')
                    ->label('Okupansi')
                    ->state(fn (Location $record) => $record->kapasitas > 0
                        ? round(($record->occupying_cages_count / $record->kapasitas) * 100).'%'
                        : '-')
                    ->badge()
                    ->color(fn (Location $record) => match (true) {
                        $record->occupying_cages_count >= $record->kapasitas => 'danger',
                        $record->occupying_cages_count > 0 => 'warning',
                        default => 'success',
                    }),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('chamber')
                    ->label('Chamber')
                    ->options(fn () => Location::query()->distinct()->orderBy('chamber')->pluck('chamber', 'chamber')),
                Tables\Filters\SelectFilter::make('status')
                    ->label('Status Lokasi')
                    ->options([
                        'aktif' => 'Aktif',
                        'nonaktif' => 'Nonaktif',
                    ]),
            ])
            ->headerActions([
                Tables\Actions\ExportAction::make()
                    ->label('Export Excel')
                    ->exporter(LocationOccupancyExporter::class)
                    ->formats([ExportFormat::Xlsx]),
                Tables\Actions\Action::make('exportPdf')
                    ->label('Export PDF')
                    ->icon('heroicon-o-document-arrow-down')
                    ->action(function () {
                        $rows = $this->getFilteredTableQuery()->get();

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
            ->defaultSort('chamber');
    }
}
