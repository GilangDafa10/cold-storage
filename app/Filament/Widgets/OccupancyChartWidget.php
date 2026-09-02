<?php

namespace App\Filament\Widgets;

use App\Models\Location;
use Filament\Widgets\ChartWidget;

/**
 * UI redesign Fase 3 (2026-09-02): breakdown okupansi lokasi (Kosong/
 * Sebagian/Penuh) sebagai doughnut -- sama alasan dengan
 * InvoiceStatusChartWidget, proporsi dari keseluruhan lebih pas
 * divisualisasikan sebagai doughnut daripada sparkline harian. Sumber
 * data SAMA PERSIS dengan `Location::occupancySummary()` yang juga
 * dipakai LaporanOkupansi & LocationSuggestionService -- satu sumber
 * kebenaran, tidak dihitung ulang terpisah dengan definisi berbeda.
 */
class OccupancyChartWidget extends ChartWidget
{
    protected static ?string $heading = 'Okupansi Lokasi';

    protected static ?string $maxHeight = '240px';

    public static function canView(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    protected function getType(): string
    {
        return 'doughnut';
    }

    /**
     * @return array{kosong: int, sebagian: int, penuh: int}
     */
    public function computeCounts(): array
    {
        $summary = Location::occupancySummary();

        return [
            'kosong' => $summary['kosong'],
            'sebagian' => $summary['sebagian'],
            'penuh' => $summary['penuh'],
        ];
    }

    protected function getData(): array
    {
        $counts = $this->computeCounts();

        return [
            'datasets' => [
                [
                    'data' => [$counts['kosong'], $counts['sebagian'], $counts['penuh']],
                    'backgroundColor' => ['#A8A29E', '#F59E0B', '#DC2626'],
                ],
            ],
            'labels' => ['Kosong', 'Sebagian', 'Penuh'],
        ];
    }
}
