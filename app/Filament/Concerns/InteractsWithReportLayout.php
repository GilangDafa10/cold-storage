<?php

namespace App\Filament\Concerns;

use App\CageStatus;
use App\Filament\Pages\LaporanAgingStock;
use App\Filament\Pages\LaporanInbound;
use App\Filament\Pages\LaporanMovementLog;
use App\Filament\Pages\LaporanOkupansi;
use App\Filament\Pages\LaporanOutbound;
use App\Filament\Pages\LaporanPiutang;
use App\Filament\Pages\LaporanStockByLocation;
use App\Filament\Pages\RoomMap;
use App\Models\Cage;
use App\Services\ReportAnalyticsService;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Validate;

trait InteractsWithReportLayout
{
    /** Reports expose detail as columns and explicit links, never a row drawer. */
    protected function reportTable(Table $table): Table
    {
        return $table->withoutRecordDrawer()->withColumnPicker()
            ->actionsColumnLabel('Aksi')
            ->actionsAlignment('center')
            ->toggleColumnsTriggerAction(fn ($action) => $action->label('Kolom')->button());
    }

    protected function reportColumns(array $columns): array
    {
        foreach ($columns as $column) {
            if (! $column->isToggleable()) {
                $column->toggleable();
            }
        }

        return $columns;
    }

    protected function reportAction(string $name, string $label, string $icon): Action
    {
        return Action::make($name)->label($label)->tooltip($label)->icon($icon)
            ->iconButton()->color('primary')
            ->extraAttributes(['class' => 'kent-report-action', 'aria-label' => $label]);
    }

    /** Preserve the scalar cage detail formerly reached through the drawer. */
    protected function reportCageColumns(array $columns): array
    {
        $details = [
            TextColumn::make('id')->label('Siklus Isi')->numeric(),
            TextColumn::make('status')->label('Status Cage')->badge()->formatStateUsing(fn (CageStatus $state) => $state->label()),
            TextColumn::make('stock_status')->label('Kondisi Stok')->badge(),
            TextColumn::make('customer.nama')->label('Pelanggan'),
            TextColumn::make('product.kode')->label('SKU'),
            TextColumn::make('product.deskripsi')->label('Deskripsi')->wrap(),
            TextColumn::make('lot_no')->label('Nomor Lot'),
            TextColumn::make('nomor_code')->label('Code'),
            TextColumn::make('pricingType.nama')->label('Jenis Tarif'),
            TextColumn::make('jumlah_dus_awal')->label('Dus Masuk')->numeric(),
            TextColumn::make('jumlah_dus_sisa')->label('Dus Sisa')->numeric(),
            TextColumn::make('net_kg')->label('Berat Sisa (kg)')->numeric(2),
            TextColumn::make('gross_kg')->label('Gross (kg)')->numeric(2),
            TextColumn::make('tare_kg')->label('Tare (kg)')->numeric(2),
            TextColumn::make('tare_alasan')->label('Alasan Koreksi Tare')->wrap(),
            TextColumn::make('palletType.nama')->label('Jenis Palet'),
            TextColumn::make('inboundOrder.no')->label('No. Inbound'),
            TextColumn::make('tgl_masuk')->label('Tanggal Masuk')->dateTime('d/m/Y H:i'),
            TextColumn::make('stack_position')->label('Level')->numeric(),
            TextColumn::make('tgl_keluar')->label('Tanggal Keluar')->dateTime('d/m/Y H:i'),
            TextColumn::make('expiry_date')->label('Kedaluwarsa')->date('d/m/Y'),
        ];
        $names = array_map(fn ($column) => $column->getName(), $columns);
        foreach ($details as $column) {
            if (! in_array($column->getName(), $names, true)) {
                $columns[] = $column->placeholder('—')->toggleable(isToggledHiddenByDefault: true);
            }
        }

        return $this->reportColumns($columns);
    }

    protected function reportCageActions(): array
    {
        return [
            $this->reportAction('riwayatCage', 'Riwayat cage', 'heroicon-o-clock')
                ->url(fn (Cage $record) => LaporanMovementLog::getUrl(['cage' => $record->id])),
            $this->reportAction('lihatLokasi', 'Lihat lokasi', 'heroicon-o-map-pin')
                ->disabled(fn (Cage $record) => ! $record->location_id)
                ->url(fn (Cage $record) => $record->location_id
                    ? RoomMap::getUrl(['location' => $record->location_id, 'cage' => $record->id]) : null),
        ];
    }

    #[Validate('required|in:week,month,quarter,year')]
    public string $reportPeriod = 'month';

    public function getHeader(): ?View
    {
        return view('filament.partials.report-header');
    }

    public function hasReportPeriod(): bool
    {
        // Occupancy is a current physical snapshot, not a history of location creation.
        return ! $this instanceof LaporanOkupansi;
    }

    public function updatedReportPeriod(): void
    {
        $this->validateOnly('reportPeriod');
        $this->resetPage($this->getTablePaginationPageName());
    }

    public function reportPeriodQuery(Builder $query): Builder
    {
        if (! $this->hasReportPeriod()) {
            return $query;
        }
        $column = match (static::class) {
            LaporanStockByLocation::class, LaporanAgingStock::class => 'tgl_masuk',
            LaporanOutbound::class => 'picked_at',
            default => 'tanggal',
        };
        $start = match ($this->reportPeriod) {
            'week' => today()->subDays(6),
            'quarter' => today()->subDays(89),
            'year' => today()->subYear()->addDay(),
            default => today()->subMonthNoOverflow()->addDay(),
        };

        if ($this instanceof LaporanPiutang) {
            // Legacy invoices have no issue date; the existing report uses creation time.
            return $query->whereRaw('COALESCE(invoices.tanggal, invoices.created_at) >= ?', [$start->toDateString()])
                ->whereRaw('COALESCE(invoices.tanggal, invoices.created_at) < ?', [today()->addDay()->toDateString()]);
        }

        return $query->where($query->qualifyColumn($column), '>=', $start->toDateString())
            ->where($query->qualifyColumn($column), '<', today()->addDay()->toDateString());
    }

    public function reportPeriodNote(): string
    {
        return match (static::class) {
            LaporanStockByLocation::class, LaporanAgingStock::class => 'Periode mengikuti tanggal masuk cage; saldo menunjukkan posisi saat ini.',
            LaporanInbound::class => 'Periode mengikuti tanggal dokumen inbound.',
            LaporanOutbound::class => 'Periode mengikuti waktu pengambilan.',
            LaporanMovementLog::class => 'Periode mengikuti tanggal pergerakan stok.',
            LaporanPiutang::class => 'Periode mengikuti tanggal invoice yang sudah terbit dan belum lunas.',
            default => 'Okupansi menunjukkan posisi saat ini, mengikuti pencarian dan filter lokasi. Lokasi diblokir tidak dihitung dalam kapasitas aktif.',
        };
    }

    public function getReportAnalytics(): array
    {
        return app(ReportAnalyticsService::class)->forPage($this);
    }

    /** Totals use the complete filtered query, including aggregate aliases, without pagination. */
    public function getReportSummary(): array
    {
        $columns = match (static::class) {
            LaporanStockByLocation::class => [
                'Total Cage' => 'COUNT(*)',
                'Total Dus' => 'COALESCE(SUM(jumlah_dus_sisa), 0)',
                'Berat Sisa (kg)' => 'COALESCE(SUM(net_kg), 0)',
                'Dus Direservasi' => 'COALESCE(SUM(CASE WHEN allocated_dus > 0 THEN allocated_dus ELSE 0 END), 0)',
                'Dus Bebas Reservasi' => 'COALESCE(SUM(CASE WHEN jumlah_dus_sisa > COALESCE(allocated_dus, 0) THEN jumlah_dus_sisa - COALESCE(allocated_dus, 0) ELSE 0 END), 0)',
            ],
            LaporanInbound::class => ['Total Order' => 'COUNT(*)', 'Total Cage' => 'COALESCE(SUM(cages_count), 0)', 'Dus Masuk' => 'COALESCE(SUM(total_dus), 0)', 'Berat Masuk (kg)' => 'COALESCE(SUM(total_berat), 0)'],
            LaporanOutbound::class => ['Total Pengambilan' => 'COUNT(*)', 'Dus Keluar' => 'COALESCE(SUM(dus_aktual), 0)', 'Berat Keluar (kg)' => 'COALESCE(SUM(net_kg_keluar), 0)'],
            LaporanMovementLog::class => ['Total Pergerakan' => 'COUNT(*)', 'Jumlah Dus' => 'COALESCE(SUM(dus), 0)', 'Berat (kg)' => 'COALESCE(SUM(net_kg), 0)'],
            LaporanPiutang::class => ['Total Invoice' => 'COUNT(*)', 'Total Piutang (Rp)' => 'COALESCE(SUM(total), 0)'],
            LaporanAgingStock::class => ['Total Cage' => 'COUNT(*)', 'Total Dus' => 'COALESCE(SUM(jumlah_dus_sisa), 0)', 'Berat Sisa (kg)' => 'COALESCE(SUM(net_kg), 0)'],
            default => [],
        };
        if (! $columns) {
            $summary = $this->getOccupancySummary();

            return ['Lokasi Aktif' => $summary['total'], 'Kosong' => $summary['kosong'], 'Terisi Sebagian' => $summary['sebagian'], 'Penuh' => $summary['penuh'], 'Okupansi (%)' => $summary['persen']];
        }
        $query = clone $this->getFilteredTableQuery();
        $expressions = [];
        foreach (array_values($columns) as $index => $expression) {
            $expressions[] = $expression.' AS metric_'.$index;
        }
        $totals = DB::query()->fromSub($query->toBase(), 'report_rows')->selectRaw(implode(', ', $expressions))->first();
        $values = [];
        foreach (array_keys($columns) as $index => $label) {
            $values[$label] = (float) $totals->{'metric_'.$index};
        }

        return $values;
    }
}
