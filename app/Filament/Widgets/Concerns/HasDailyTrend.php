<?php

namespace App\Filament\Widgets\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * UI redesign Fase 3 (2026-09-02): dipakai StatsOverviewWidget baru
 * (Inbound/Outbound Overview) buat isi sparkline chart mini per Stat.
 *
 * Grouping tanggal dilakukan di PHP (bukan `GROUP BY` SQL mentah dengan
 * nama kolom disisipkan langsung) supaya portable tanpa peduli tipe
 * kolom (date vs datetime, misal `picked_at` punya jam:menit sedangkan
 * `tanggal`/`tgl_masuk` murni tanggal) atau driver DB (SQLite di test,
 * Postgres di production, beda fungsi DATE()) -- window datanya kecil
 * (7 hari untuk dashboard), jadi tidak masalah performa ambil baris
 * mentah lalu dikelompokkan di PHP.
 */
trait HasDailyTrend
{
    protected function trendDays(): int
    {
        return 7;
    }

    /**
     * @param  Builder<*>  $query
     * @return array<int, int>  Elemen sebanyak trendDays(), urut kronologis (paling lama duluan), tanggal tanpa data = 0.
     */
    protected function dailyCountTrend(Builder $query, string $dateColumn): array
    {
        $days = $this->trendDays();
        $from = now()->subDays($days - 1)->startOfDay();

        $rows = (clone $query)->where($dateColumn, '>=', $from)->get([$dateColumn]);

        $byDate = $rows
            ->groupBy(fn ($row) => Carbon::parse($row->{$dateColumn})->toDateString())
            ->map(fn (Collection $group) => $group->count());

        return $this->fillDays($byDate, $days);
    }

    /**
     * @param  Builder<*>  $query
     * @return array<int, float>
     */
    protected function dailySumTrend(Builder $query, string $dateColumn, string $sumColumn): array
    {
        $days = $this->trendDays();
        $from = now()->subDays($days - 1)->startOfDay();

        $rows = (clone $query)->where($dateColumn, '>=', $from)->get([$dateColumn, $sumColumn]);

        $byDate = $rows
            ->groupBy(fn ($row) => Carbon::parse($row->{$dateColumn})->toDateString())
            ->map(fn (Collection $group) => (float) $group->sum($sumColumn));

        return $this->fillDays($byDate, $days, 0.0);
    }

    /**
     * @param  Collection<string, int|float>  $byDate
     * @return array<int, int|float>
     */
    protected function fillDays(Collection $byDate, int $days, int|float $default = 0): array
    {
        $filled = [];

        for ($i = $days - 1; $i >= 0; $i--) {
            $date = now()->subDays($i)->toDateString();
            $filled[] = $byDate[$date] ?? $default;
        }

        return $filled;
    }
}
