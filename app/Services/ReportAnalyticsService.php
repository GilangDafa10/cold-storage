<?php

namespace App\Services;

use App\Filament\Pages\LaporanAgingStock;
use App\Filament\Pages\LaporanInbound;
use App\Filament\Pages\LaporanMovementLog;
use App\Filament\Pages\LaporanOkupansi;
use App\Filament\Pages\LaporanOutbound;
use App\Filament\Pages\LaporanPiutang;
use App\Filament\Pages\LaporanStockByLocation;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Bounded SQL aggregates from the same filtered source as the report table. */
class ReportAnalyticsService
{
    public function forPage(object $page): array
    {
        $source = (clone $page->getFilteredTableQuery())->reorder()->toBase();
        $base = fn (): Builder => DB::query()->fromSub(clone $source, 'r');
        $summary = $page->getReportSummary();
        $metric = fn ($label, $value, $note = '', $decimals = 0) => compact('label', 'value', 'note', 'decimals');
        $group = function (Builder $query, string $label, string $value): array {
            return $query->selectRaw("{$label} AS label, {$value} AS value")->groupByRaw($label)->orderByDesc('value')->get()
                ->map(fn ($row) => ['label' => (string) ($row->label ?? 'Tanpa data'), 'value' => (float) $row->value])->all();
        };
        $dateColumn = 'r.tanggal';
        $lineValue = 'COUNT(*)';
        $lineTitle = 'Tren transaksi';
        $lineUnit = 'transaksi';
        $note = $page->reportPeriodNote();
        $secondary = [];
        switch ($page::class) {
            case LaporanStockByLocation::class:
            case LaporanAgingStock::class:
                $dateColumn = 'r.tgl_masuk';
                $lineTitle = 'Tanggal masuk stok tersimpan';
                $lineUnit = 'cage';
                $daily = $this->daily($base(), $dateColumn, $lineValue);
                if ($page instanceof LaporanAgingStock) {
                    $counts = [0, 0, 0, 0];
                    $weightedAge = 0;
                    foreach ($daily as $row) {
                        $age = max(0, (int) Carbon::parse($row['date'])->startOfDay()->diffInDays(today()));
                        $counts[$age <= 30 ? 0 : ($age <= 60 ? 1 : ($age <= 90 ? 2 : 3))] += $row['value'];
                        $weightedAge += $age * $row['value'];
                    }
                    $total = array_sum($counts);
                    $metrics = [$metric('Usia rata-rata', $total ? $weightedAge / $total : 0, 'hari · '.$total.' cage tersimpan', 1), $metric('Stok > 90 hari', $counts[3], 'cage · total '.number_format($summary['Total Dus'], 0, ',', '.').' dus')];
                    $bars = array_map(fn ($label, $value) => compact('label', 'value'), ['0–30 hari', '31–60 hari', '61–90 hari', '> 90 hari'], $counts);
                    $barTitle = 'Kelompok umur stok';
                } else {
                    $metrics = [$metric('Total cage', $summary['Total Cage'], number_format($summary['Total Dus'], 0, ',', '.').' dus tersimpan'), $metric('Dus bebas reservasi', $summary['Dus Bebas Reservasi'], number_format($summary['Dus Direservasi'], 0, ',', '.').' dus direservasi')];
                    $bars = $group($base()->leftJoin('locations as l', 'l.id', '=', 'r.location_id'), 'l.chamber', 'COUNT(*)');
                    $bars = array_map(fn ($r) => ['label' => 'Kamar '.$r['label'], 'value' => $r['value']], $bars);
                    $barTitle = 'Stok per kamar';
                }
                $barUnit = 'cage';
                $note .= ' Grafik waktu menunjukkan tanggal masuk cage yang masih tersimpan, bukan saldo stok historis.';
                break;
            case LaporanInbound::class:
                $metrics = [$metric('Order masuk', $summary['Total Order'], number_format($summary['Total Cage'], 0, ',', '.').' cage diterima'), $metric('Berat masuk (kg)', $summary['Berat Masuk (kg)'], number_format($summary['Dus Masuk'], 0, ',', '.').' dus masuk', 2)];
                $bars = $group($base()->leftJoin('customers as c', 'c.id', '=', 'r.customer_id'), 'c.nama', 'COALESCE(SUM(r.total_berat), 0)');
                $barTitle = 'Penerimaan per pelanggan';
                $barUnit = 'kg';
                $lineTitle = 'Tren berat masuk';
                $lineUnit = 'kg';
                $lineValue = 'COALESCE(SUM(r.total_berat), 0)';
                break;
            case LaporanOutbound::class:
                $metrics = [$metric('Order outbound', $base()->distinct()->count('r.outbound_id'), $summary['Total Pengambilan'].' pengeluaran terkonfirmasi'), $metric('Dus keluar', $summary['Dus Keluar'], number_format($summary['Berat Keluar (kg)'], 2, ',', '.').' kg keluar')];
                $bars = $group($base()->leftJoin('outbound_lines as ol', 'ol.id', '=', 'r.outbound_line_id')->leftJoin('products as p', 'p.id', '=', 'ol.product_id'), 'p.kode', 'COALESCE(SUM(r.dus_aktual), 0)');
                $barTitle = 'Produk keluar';
                $barUnit = 'dus';
                $dateColumn = 'r.gateout_at';
                $lineTitle = 'Tren dus keluar';
                $lineUnit = 'dus';
                $lineValue = 'COALESCE(SUM(r.dus_aktual), 0)';
                break;
            case LaporanMovementLog::class:
                $metrics = [$metric('Total pergerakan', $summary['Total Pergerakan'], number_format($summary['Jumlah Dus'], 0, ',', '.').' dus bergerak'), $metric('Berat bergerak (kg)', $summary['Berat (kg)'], 'Seluruh jenis pergerakan terpilih', 2)];
                $bars = $group($base(), 'r.tipe', 'COUNT(*)');
                $barTitle = 'Jenis pergerakan';
                $barUnit = 'transaksi';
                $lineTitle = 'Tren pergerakan';
                break;
            case LaporanPiutang::class:
                $metrics = [$metric('Total piutang (Rp)', $summary['Total Piutang (Rp)'], 'Invoice terbit yang belum lunas'), $metric('Invoice belum lunas', $summary['Total Invoice'], 'Dalam periode terpilih')];
                $bars = $group($base()->leftJoin('customers as c', 'c.id', '=', 'r.customer_id'), 'c.nama', 'COALESCE(SUM(r.total), 0)');
                $barTitle = 'Piutang per pelanggan';
                $barUnit = 'Rp';
                $dateColumn = 'COALESCE(r.tanggal, r.created_at)';
                $lineTitle = 'Invoice terbit belum lunas';
                $lineUnit = 'Rp';
                $lineValue = 'COALESCE(SUM(r.total), 0)';
                $note .= ' Grafik waktu mengikuti tanggal terbit, bukan riwayat saldo piutang.';
                break;
            case LaporanOkupansi::class:
                $occupancy = $page->getOccupancySummary();
                $bounded = $occupancy['capacity'] > 0;
                $metrics = [$bounded
                    ? $metric('Okupansi saat ini', $occupancy['persen'], 'Kapasitas berbatas · '.$occupancy['unlimited'].' lokasi tanpa batas', 1)
                    : $metric('Lokasi terisi', $occupancy['total'] - $occupancy['kosong'], ($occupancy['total'] ? 'Kapasitas tidak dibatasi · '.$occupancy['occupied'].' cage tersimpan' : 'Belum ada lokasi aktif')),
                    $metric('Lokasi kosong', $summary['Kosong'], $summary['Lokasi Aktif'].' lokasi aktif')];
                $rooms = $base()->where('r.status', '!=', 'blocked')->when($bounded, fn (Builder $query) => $query->whereNotNull('r.kapasitas'))
                    ->selectRaw('r.chamber AS label, SUM(r.kapasitas) AS capacity, SUM(r.occupying_cages_count) AS occupied')->groupBy('r.chamber')->orderBy('r.chamber')->get();
                $bars = $rooms->map(fn ($r) => ['label' => 'Kamar '.$r->label, 'value' => $bounded ? ($r->capacity > 0 ? round($r->occupied / $r->capacity * 100, 1) : 0) : (float) $r->occupied])->all();
                $line = $rooms->map(fn ($r) => ['label' => 'Kamar '.$r->label, 'value' => (float) $r->occupied])->all();
                $secondary = $bounded ? $rooms->map(fn ($r) => ['label' => 'Kamar '.$r->label, 'value' => (float) $r->capacity])->all() : [];
                $barTitle = $bounded ? 'Okupansi per kamar' : 'Cage tersimpan per kamar';
                $barUnit = $bounded ? '%' : 'cage';
                $lineTitle = $bounded ? 'Terisi & kapasitas per kamar' : 'Cage tersimpan per kamar';
                $lineUnit = 'cage';
                $note .= $bounded ? ' Grafik memakai lokasi berkapasitas berbatas; '.$occupancy['unlimited'].' lokasi tanpa batas tidak masuk persentase.' : ' Kapasitas lokasi tidak dibatasi; jumlah lokasi terisi dan cage ditampilkan tanpa persentase kapasitas.';
                break;
            default:
                return [];
        }
        if (! isset($line)) {
            $daily ??= $this->daily($base(), $dateColumn, $lineValue);
            $line = $this->timeline($page, $daily);
        }
        if (count($bars) > 4) {
            $remainder = array_slice($bars, 3);
            $otherValue = array_sum(array_column($remainder, 'value'));
            if ($page instanceof LaporanOkupansi && $barUnit === '%') {
                $otherRooms = $rooms->slice(3);
                $capacity = (float) $otherRooms->sum('capacity');
                $otherValue = $capacity > 0 ? round($otherRooms->sum('occupied') / $capacity * 100, 1) : 0;
            }
            $bars = [...array_slice($bars, 0, 3), ['label' => 'Lainnya', 'value' => $otherValue]];
        }

        return compact('metrics', 'bars', 'barTitle', 'barUnit', 'line', 'lineTitle', 'lineUnit', 'secondary', 'note');
    }

    /** Aggregate the full filtered result without hydrating every location. */
    public function occupancySummary(\Illuminate\Database\Eloquent\Builder $query): array
    {
        $source = (clone $query)->where('status', '!=', 'blocked')->reorder()->toBase();
        $row = DB::query()->fromSub($source, 'locations_summary')->selectRaw('
            COUNT(*) AS total,
            COALESCE(SUM(CASE WHEN kapasitas IS NULL THEN 1 ELSE 0 END), 0) AS unlimited,
            COALESCE(SUM(CASE WHEN occupying_cages_count = 0 THEN 1 ELSE 0 END), 0) AS kosong,
            COALESCE(SUM(CASE WHEN kapasitas IS NOT NULL AND occupying_cages_count >= kapasitas THEN 1 ELSE 0 END), 0) AS penuh,
            COALESCE(SUM(CASE WHEN occupying_cages_count > 0 AND (kapasitas IS NULL OR occupying_cages_count < kapasitas) THEN 1 ELSE 0 END), 0) AS sebagian,
            COALESCE(SUM(kapasitas), 0) AS capacity,
            COALESCE(SUM(CASE WHEN kapasitas IS NOT NULL THEN occupying_cages_count ELSE 0 END), 0) AS used,
            COALESCE(SUM(occupying_cages_count), 0) AS occupied
        ')->first();
        $result = array_map('intval', (array) $row);
        $result['persen'] = $result['capacity'] > 0 ? round($result['used'] / $result['capacity'] * 100, 1) : 0.0;

        return $result;
    }

    private function daily(Builder $query, string $date, string $value): array
    {
        return $query->whereNotNull(DB::raw($date))->selectRaw("DATE({$date}) AS day, {$value} AS value")
            ->groupByRaw("DATE({$date})")->orderBy('day')->get()
            ->map(fn ($row) => ['date' => (string) $row->day, 'value' => (float) $row->value])->all();
    }

    private function timeline(object $page, array $daily): array
    {
        $start = $page->reportPeriodStart();
        if ($page->reportPeriod === 'all' && $daily) {
            $start = Carbon::parse(min(array_column($daily, 'date')))->startOfDay();
        }
        $end = today();
        foreach ($page->tableFilters ?? [] as $filter) {
            if (! is_array($filter)) {
                continue;
            }
            foreach (['dari', 'sampai'] as $boundary) {
                if (empty($filter[$boundary])) {
                    continue;
                }
                try {
                    $date = Carbon::parse($filter[$boundary])->startOfDay();
                } catch (\Throwable) {
                    continue;
                }
                if ($boundary === 'dari' && $date->greaterThan($start)) {
                    $start = $date;
                }
                if ($boundary === 'sampai' && $date->lessThan($end)) {
                    $end = $date;
                }
            }
        }
        if ($start->greaterThan($end)) {
            return [];
        }
        $days = (int) $start->diffInDays($end) + 1;
        $step = max(1, (int) ceil($days / 10));
        $buckets = [];
        for ($i = 0; $i < $days; $i += $step) {
            $label = $start->copy()->addDays($i)->format('d M');
            $buckets[] = ['label' => $label, 'value' => 0.0];
        }
        foreach ($daily as $row) {
            $offset = (int) $start->diffInDays(Carbon::parse($row['date']), false);
            if ($offset >= 0 && $offset < $days) {
                $buckets[(int) floor($offset / $step)]['value'] += $row['value'];
            }
        }

        return $buckets;
    }
}
