<?php

namespace App\Filament\Pages;

use App\Filament\Exports\InboundOrderExporter;
use App\Models\Customer;
use App\Models\InboundOrder;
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
 * Laporan Inbound (screen 17, prd.md §5.5: "Inbound | Per periode / per
 * order").
 *
 * ⚠️ DRAFT — TIDAK seperti Stock by Location/Aging/Okupansi yang punya
 * daftar kolom eksplisit di prd.md §5.5, "Laporan Inbound" cuma dapat
 * frasa pendek "Per periode / per order" tanpa spesifikasi kolom sama
 * sekali. Dibuat atas permintaan eksplisit user (2026-08-26) sebagai
 * titik awal draft, bukan karena sudah ada kepastian bentuknya.
 *
 * Interpretasi yang dipakai di sini: satu baris = satu Inbound Order
 * (memenuhi "per order"), dengan filter tanggal untuk memenuhi "per
 * periode" — ringkasan jumlah cage/dus/berat per order, bukan detail per
 * cage (itu sudah ada di Laporan Stock by Location kalau order-nya masih
 * aktif, atau Kartu Stock/Movement Log untuk riwayat). Kalau ternyata
 * yang dimaksud beda (mis. rekap per periode dalam satu baris tanpa
 * pecah per order, atau kolom tertentu yang wajib ada), WAJIB direvisi
 * setelah dikonfirmasi user — jangan dianggap final.
 */
class LaporanInbound extends Page implements HasTable
{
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

    public static function reportQuery(): Builder
    {
        return InboundOrder::query()
            ->withCount('cages')
            ->withSum('cages as total_dus', 'jumlah_dus_awal')
            ->withSum('cages as total_berat', 'net_kg')
            ->with('customer');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => static::reportQuery())
            ->columns([
                Tables\Columns\TextColumn::make('no')->label('No. Order')->weight('bold')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('customer.nama')->label('Pelanggan')->sortable(),
                Tables\Columns\TextColumn::make('supplier')->label('Supplier'),
                Tables\Columns\TextColumn::make('tanggal')->label('Tanggal')->date('d/m/Y')->sortable(),
                Tables\Columns\TextColumn::make('container_no')->label('No. Container'),
                Tables\Columns\TextColumn::make('asn_no')->label('No. ASN'),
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
                Tables\Columns\TextColumn::make('cages_count')->label('Jumlah Cage')->numeric()
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('Total')),
                Tables\Columns\TextColumn::make('total_dus')->label('Total Dus')->numeric()
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('Total')),
                Tables\Columns\TextColumn::make('total_berat')->label('Total Berat Bersih (kg)')->numeric()
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('Total')),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('customer')
                    ->label('Pelanggan')
                    ->options(fn () => Customer::pluck('nama', 'id'))
                    ->query(fn (Builder $query, array $data) => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $query, $customerId) => $query->where('customer_id', $customerId)
                    )),
                Tables\Filters\SelectFilter::make('status')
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
                    ->exporter(InboundOrderExporter::class)
                    ->formats([ExportFormat::Xlsx]),
                Tables\Actions\Action::make('exportPdf')
                    ->label('Export PDF')
                    ->icon('heroicon-o-document-arrow-down')
                    ->action(function () {
                        $rows = $this->getFilteredTableQuery()->get();

                        $pdf = Pdf::loadView('pdf.laporan-inbound', ['rows' => $rows])
                            ->setPaper('a4', 'landscape');

                        return response()->streamDownload(
                            fn () => print ($pdf->output()),
                            'laporan-inbound-'.now()->format('Ymd-His').'.pdf'
                        );
                    }),
            ])
            ->defaultSort('tanggal', 'desc');
    }
}
