<?php

namespace App\Filament\Widgets\Concerns;

use App\DashboardPeriod;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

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
 * Agregasi dilakukan di SQL; hanya bucket grafik yang dibaca ke PHP.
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
        return $this->aggregateBuckets($query, $dateColumn, null);
    }

    protected function bucketSums(Builder $query, string $dateColumn, string $sumColumn): array
    {
        return $this->aggregateBuckets($query, $dateColumn, $sumColumn);
    }

    /** SQL date grouping works for ISO date/datetime columns in SQLite and PostgreSQL. */
    protected function aggregateBuckets(Builder $query, string $dateColumn, ?string $sumColumn): array
    {
        $period = $this->period();
        $source = (clone $query)->whereBetween($dateColumn, [$period->start(), $period->end()])->reorder();
        if ($source->getQuery()->columns === null) {
            $source->select(array_filter([$dateColumn, $sumColumn]));
        }
        $grammar = $source->getQuery()->getGrammar();
        $column = $grammar->wrap('period_rows.'.last(explode('.', $dateColumn)));
        $bucket = $period->bucketUnit() === 'month' ? "SUBSTR(CAST({$column} AS TEXT), 1, 7)" : "DATE({$column})";
        $value = $sumColumn === null ? 'COUNT(*)' : 'COALESCE(SUM('.$grammar->wrap('period_rows.'.$sumColumn).'), 0)';
        $totals = DB::query()->fromSub($source->toBase(), 'period_rows')
            ->selectRaw("{$bucket} AS bucket, {$value} AS value")->groupByRaw($bucket)->pluck('value', 'bucket')
            ->map(fn ($value) => $sumColumn === null ? (int) $value : (float) $value);

        return $this->fillBuckets($totals, $sumColumn === null ? 0 : 0.0);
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
     * sebelumnya -- dipakai kartu angka untuk menampilkan selisih.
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
     * Selisih ringkas: "+3" / "-2" / "0", dengan satuan bila ada.
     * Dipisah jadi method sendiri supaya bisa dites tanpa parsing teks
     * Stat yang sudah jadi.
     */
    protected function deltaDescription(int|float $current, int|float $previous, string $unit = ''): string
    {
        $delta = round($current - $previous, 2);
        $unit = $unit === '' ? '' : ' '.$unit;

        return match (true) {
            $delta > 0 => '+'.$this->formatDelta($delta).$unit,
            $delta < 0 => $this->formatDelta($delta).$unit,
            default => '0'.$unit,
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
