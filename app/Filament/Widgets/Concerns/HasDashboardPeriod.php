<?php

namespace App\Filament\Widgets\Concerns;

use App\DashboardPeriod;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Dipakai widget Dashboard/Home yang ikut filter periode (2026-09-04,
 * user minta "jangan today aja"). `InteractsWithPageFilters` bawaan
 * Filament yang mengalirkan state filter dari halaman ke widget --
 * properti `$filters` di trait itu ditandai `#[Reactive]`, jadi begitu
 * user klik tombol periode lain widget ini otomatis dirender ulang
 * (untuk ChartWidget, `ChartWidget::rendering()` ikut jalan lalu
 * men-dispatch `updateChartData` ke Chart.js -- chart ikut berubah tanpa
 * reload halaman).
 *
 * Agregasi per bucket sengaja dilakukan di PHP (ambil baris mentah lalu
 * `groupBy`), BUKAN `GROUP BY` SQL dengan fungsi tanggal -- alasan sama
 * persis dengan yang sudah didokumentasikan di HasDailyTrend: portable
 * apa pun tipe kolomnya (date vs datetime) dan apa pun driver DB-nya
 * (SQLite di test, Postgres di production, fungsi DATE()-nya beda).
 * Bedanya dengan HasDailyTrend: di sana window-nya selalu 7 hari tetap,
 * di sini ikut periode pilihan user (maksimal 12 bulan) -- lebih banyak
 * baris, tapi kolom yang di-select dibatasi seperlunya (tanggal + kolom
 * yang dijumlah saja) sehingga tetap ringan untuk skala data app ini.
 */
trait HasDashboardPeriod
{
    use InteractsWithPageFilters;

    protected function period(): DashboardPeriod
    {
        return DashboardPeriod::fromFilter($this->filters['period'] ?? null);
    }

    /**
     * Jumlah baris per bucket chart, urut kronologis, bucket tanpa data = 0.
     *
     * @param  Builder<*>  $query
     * @return array<int, int>
     */
    protected function bucketCounts(Builder $query, string $dateColumn): array
    {
        return $this->fillBuckets(
            $this->rowsInPeriod($query, $dateColumn, [$dateColumn])
                ->groupBy(fn ($row) => $this->period()->bucketKeyFor(Carbon::parse($row->{$dateColumn})))
                ->map(fn (Collection $group) => $group->count()),
            0,
        );
    }

    /**
     * Total satu kolom numerik per bucket chart, urut kronologis.
     *
     * @param  Builder<*>  $query
     * @return array<int, float>
     */
    protected function bucketSums(Builder $query, string $dateColumn, string $sumColumn): array
    {
        return $this->fillBuckets(
            $this->rowsInPeriod($query, $dateColumn, [$dateColumn, $sumColumn])
                ->groupBy(fn ($row) => $this->period()->bucketKeyFor(Carbon::parse($row->{$dateColumn})))
                ->map(fn (Collection $group) => (float) $group->sum($sumColumn)),
            0.0,
        );
    }

    /**
     * @param  Builder<*>  $query
     * @return Collection<int, object>
     */
    protected function rowsInPeriod(Builder $query, string $dateColumn, array $columns): Collection
    {
        $period = $this->period();

        $query = (clone $query)->whereBetween($dateColumn, [$period->start(), $period->end()]);

        // Share identical chart inputs only during a read-only Home render.
        // POST updates and other pages always read fresh data.
        if (request()->isMethod('GET') && request()->routeIs('filament.admin.pages.dashboard')) {
            $key = 'wms.chart.'.hash('sha256', serialize([
                $query->getModel()->getConnectionName(), $query->toSql(), $query->getBindings(), $columns,
            ]));

            if (! request()->attributes->has($key)) {
                request()->attributes->set($key, $query->get($columns));
            }

            return request()->attributes->get($key);
        }

        return $query->get($columns);
    }

    /**
     * @param  Collection<string, int|float>  $byBucket
     * @return array<int, int|float>
     */
    protected function fillBuckets(Collection $byBucket, int|float $default): array
    {
        return collect($this->period()->buckets())
            ->map(fn (array $bucket) => $byBucket[$bucket['key']] ?? $default)
            ->all();
    }

    /** @return array<int, string> Label sumbu X, sejajar dengan hasil bucket*(). */
    protected function bucketLabels(): array
    {
        return collect($this->period()->buckets())->pluck('label')->all();
    }

    /**
     * Hitungan total dalam periode berjalan & periode pembanding
     * sebelumnya -- dipakai kartu angka untuk deskripsi "+3 dari 7 hari
     * sebelumnya".
     *
     * @param  Builder<*>  $query
     * @return array{current: int, previous: int}
     */
    protected function countWithComparison(Builder $query, string $dateColumn): array
    {
        return array_map('intval', $this->comparisonTotals($query, $dateColumn, '1'));
    }

    /**
     * @param  Builder<*>  $query
     * @return array{current: float, previous: float}
     */
    protected function sumWithComparison(Builder $query, string $dateColumn, string|Expression $sumColumn): array
    {
        $grammar = $query->getQuery()->getGrammar();
        $expression = $sumColumn instanceof Expression ? $sumColumn->getValue($grammar) : $grammar->wrap($sumColumn);

        return $this->comparisonTotals($query, $dateColumn, $expression);
    }

    /** Calculate both comparison windows in one round trip (SQLite and PostgreSQL). */
    protected function comparisonTotals(Builder $query, string $dateColumn, string $expression): array
    {
        $period = $this->period();
        $column = $query->getQuery()->getGrammar()->wrap($dateColumn);
        $total = (clone $query)
            ->whereBetween($dateColumn, [$period->previousStart(), $period->end()])
            ->toBase()
            ->selectRaw("COALESCE(SUM(CASE WHEN {$column} BETWEEN ? AND ? THEN {$expression} ELSE 0 END), 0) AS current_total, COALESCE(SUM(CASE WHEN {$column} BETWEEN ? AND ? THEN {$expression} ELSE 0 END), 0) AS previous_total", [
                $period->start(), $period->end(), $period->previousStart(), $period->previousEnd(),
            ])->first();

        return ['current' => (float) $total->current_total, 'previous' => (float) $total->previous_total];
    }

    /**
     * "+3 dari 7 hari sebelumnya" / "-2 ..." / "sama dengan ...".
     * Dipisah jadi method sendiri supaya bisa dites tanpa parsing teks
     * Stat yang sudah jadi.
     */
    protected function deltaDescription(int|float $current, int|float $previous, string $unit = ''): string
    {
        $delta = round($current - $previous, 2);
        $suffix = $this->period()->comparisonLabel();
        $unit = $unit === '' ? '' : ' '.$unit;

        return match (true) {
            $delta > 0 => '+'.$this->formatDelta($delta).$unit.' '.$suffix,
            $delta < 0 => $this->formatDelta($delta).$unit.' '.$suffix,
            default => 'sama dengan '.$suffix,
        };
    }

    protected function formatDelta(float $delta): string
    {
        // Angka bulat tampil tanpa ",00" (jumlah order), angka pecahan
        // tetap 2 desimal (berat kg) -- satu helper, dua kebutuhan.
        return floor(abs($delta)) === abs($delta)
            ? number_format($delta)
            : number_format($delta, 2);
    }

    protected function deltaIcon(int|float $current, int|float $previous): ?string
    {
        return match (true) {
            $current > $previous => 'heroicon-m-arrow-trending-up',
            $current < $previous => 'heroicon-m-arrow-trending-down',
            default => null,
        };
    }
}
