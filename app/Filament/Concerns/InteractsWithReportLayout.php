<?php

namespace App\Filament\Concerns;

use App\Filament\Pages\LaporanAgingStock;
use App\Filament\Pages\LaporanInbound;
use App\Filament\Pages\LaporanMovementLog;
use App\Filament\Pages\LaporanOkupansi;
use App\Filament\Pages\LaporanOutbound;
use App\Filament\Pages\LaporanPiutang;
use App\Filament\Pages\LaporanStockByLocation;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Validate;

trait InteractsWithReportLayout
{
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
        return app(\App\Services\ReportAnalyticsService::class)->forPage($this);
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
