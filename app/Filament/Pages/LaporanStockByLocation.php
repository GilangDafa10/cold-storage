<?php

namespace App\Filament\Pages;

use App\CageStatus;
use App\Filament\Exports\CageExporter;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\Location;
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

    protected static ?string $navigationLabel = 'Stock by Location';

    // Review #1 3.6: URL Inggris, teks layar Indonesia.
    protected static ?string $slug = 'stock-by-location-report';

    protected static ?string $title = 'Laporan Stock by Location';

    protected static string $view = 'filament.pages.laporan-stock-by-location';

    /** Cage yang dianggap "di lokasi" untuk laporan ini — bukan PENDING (belum ditaruh) atau OUT (sudah keluar). */
    public static function reportQuery(): Builder
    {
        return Cage::query()
            ->whereIn('status', [CageStatus::STORED, CageStatus::PARTIAL, CageStatus::PICKED])
            ->with(['product', 'customer', 'location', 'palletType', 'inboundOrder']);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => static::reportQuery())
            ->columns([
                Tables\Columns\TextColumn::make('product.kode')->label('Product')->searchable(),
                Tables\Columns\TextColumn::make('product.deskripsi')->label('Description'),
                Tables\Columns\TextColumn::make('product.pallet_denomination')->label('Pallet Denomination')->placeholder('—'),
                Tables\Columns\TextColumn::make('jumlah_dus_sisa')->label('QTY On Hand')->numeric()->sortable(),
                Tables\Columns\TextColumn::make('qty_available')
                    ->label('QTY Available')
                    ->state(fn (Cage $record) => $record->stock_status === 'Normal' ? $record->jumlah_dus_sisa : 0),
                Tables\Columns\TextColumn::make('cage_id')->label('Cage/Pallet Number')->searchable()->fontFamily('mono'),
                Tables\Columns\TextColumn::make('location.kode')->label('Location')->sortable(),
                Tables\Columns\TextColumn::make('product.uom')->label('UOM'),
                Tables\Columns\TextColumn::make('stock_status')
                    ->label('Stock Status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'Normal' => 'success',
                        'Hold' => 'warning',
                        'Damaged' => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('lot_no')->label('Lot Number'),
                Tables\Columns\TextColumn::make('expiry_date')->label('Expiry Date')->date('d/m/Y'),
                Tables\Columns\TextColumn::make('inboundOrder.tanggal')->label('Document Date')->date('d/m/Y'),
                Tables\Columns\TextColumn::make('inboundOrder.asn_no')->label('ASN No'),
                Tables\Columns\TextColumn::make('net_kg')->label('Berat Bersih (kg)')->numeric()->sortable()
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('Total')),
                Tables\Columns\TextColumn::make('customer.nama')->label('Pelanggan')->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('customer_id')
                    ->label('Pelanggan')
                    ->options(fn () => Customer::pluck('nama', 'id')),
                Tables\Filters\SelectFilter::make('product_id')
                    ->label('Produk')
                    ->options(fn () => Product::pluck('kode', 'id')),
                Tables\Filters\SelectFilter::make('location_id')
                    ->label('Lokasi')
                    ->options(fn () => Location::pluck('kode', 'id')),
                Tables\Filters\Filter::make('tgl_masuk')
                    ->form([
                        DatePicker::make('dari')->label('Tanggal Masuk Dari'),
                        DatePicker::make('sampai')->label('Tanggal Masuk Sampai'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['dari'] ?? null, fn (Builder $q, $date) => $q->whereDate('tgl_masuk', '>=', $date))
                            ->when($data['sampai'] ?? null, fn (Builder $q, $date) => $q->whereDate('tgl_masuk', '<=', $date));
                    }),
            ])
            ->headerActions([
                Tables\Actions\ExportAction::make()
                    ->label('Export Excel')
                    ->exporter(CageExporter::class)
                    ->formats([ExportFormat::Xlsx]),
                Tables\Actions\Action::make('exportPdf')
                    ->label('Export PDF')
                    ->icon('heroicon-o-document-arrow-down')
                    ->action(function () {
                        $rows = $this->getFilteredTableQuery()->get();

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
                    ->color('gray')
                    ->url(fn (Cage $record) => \App\Filament\Resources\CageResource::getUrl('view', ['record' => $record])),
            ])
            ->defaultSort('tgl_masuk');
    }
}
