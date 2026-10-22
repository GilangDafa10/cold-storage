<?php

namespace App\Filament\Widgets;

use App\CageStatus;
use App\Filament\Widgets\Concerns\HasDashboardPeriod;
use App\Models\Cage;
use App\Models\InboundOrder;
use App\Models\OutboundOrder;
use App\Models\Pick;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;

class WarehouseActivityChartWidget extends ChartWidget
{
    use HasDashboardPeriod;

    protected static bool $isLazy = false;

    protected static ?string $pollingInterval = '60s';

    protected static ?string $maxHeight = '320px';

    public static function canView(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    public function getHeading(): string
    {
        return 'Aktivitas Gudang';
    }

    public function getDescription(): string
    {
        return $this->period()->rangeLabel().' · Order, cage dibuat, dan pick terkonfirmasi.';
    }

    public function computeSeries(): array
    {
        return [
            'labels' => $this->bucketLabels(),
            'inbound' => $this->bucketCounts(InboundOrder::query(), 'tanggal'),
            'outbound' => $this->bucketCounts(OutboundOrder::query(), 'tanggal'),
            'cages' => $this->bucketCounts(Cage::query(), 'tgl_masuk'),
            'picks' => $this->bucketCounts(Pick::query()->whereNotNull('picked_at'), 'picked_at'),
            // Status sekarang untuk kelompok cage menurut tanggal masuknya.
            'waiting' => $this->bucketCounts(Cage::query()->where('status', CageStatus::PENDING), 'tgl_masuk'),
            'placed' => $this->bucketCounts(Cage::query()->where('status', '!=', CageStatus::PENDING), 'tgl_masuk'),
        ];
    }

    protected function getData(): array
    {
        $series = $this->computeSeries();

        return [
            'labels' => $series['labels'],
            'datasets' => [
                [
                    'type' => 'bar', 'label' => 'Inbound Order', 'unit' => 'order',
                    'data' => $series['inbound'], 'backgroundColor' => '#259465',
                    'borderRadius' => ['topLeft' => 9, 'topRight' => 9, 'bottomLeft' => 0, 'bottomRight' => 0], 'borderSkipped' => 'bottom', 'borderWidth' => 0, 'maxBarThickness' => 26, 'order' => 1,
                    'putawayWaiting' => $series['waiting'], 'putawayPlaced' => $series['placed'],
                ],
                [
                    'type' => 'bar', 'label' => 'Outbound Order', 'unit' => 'order',
                    'data' => $series['outbound'], 'backgroundColor' => '#D8663E',
                    'borderRadius' => ['topLeft' => 9, 'topRight' => 9, 'bottomLeft' => 0, 'bottomRight' => 0], 'borderSkipped' => 'bottom', 'borderWidth' => 0, 'maxBarThickness' => 26, 'order' => 1,
                ],
                [
                    'type' => 'line', 'label' => 'Cage Dibuat', 'unit' => 'cage',
                    'data' => $series['cages'], 'borderColor' => '#074E37', 'backgroundColor' => '#074E37', 'pointBackgroundColor' => '#074E37', 'pointBorderColor' => '#074E37',
                    'cubicInterpolationMode' => 'monotone', 'borderWidth' => 2, 'pointRadius' => 3, 'fill' => false, 'order' => 0,
                ],
                [
                    'type' => 'line', 'label' => 'Pick Terkonfirmasi', 'unit' => 'pick',
                    'data' => $series['picks'], 'borderColor' => '#9D3B21', 'backgroundColor' => '#9D3B21', 'pointBackgroundColor' => '#9D3B21', 'pointBorderColor' => '#9D3B21',
                    'cubicInterpolationMode' => 'monotone', 'borderWidth' => 2, 'borderDash' => [5, 4], 'pointRadius' => 3, 'fill' => false, 'order' => 0,
                ],
            ],
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): RawJs
    {
        return RawJs::make(<<<'JS'
            {
                aspectRatio: 1.2,
                animation: { duration: 350 },
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8, padding: 14 } },
                    tooltip: {
                        padding: 12,
                        callbacks: {
                            label: (context) => ' ' + context.dataset.label + ': ' + Number(context.parsed.y).toLocaleString('id-ID') + ' ' + context.dataset.unit,
                            afterBody: (items) => {
                                if (!items.length) return [];
                                const source = items[0].chart.data.datasets.find(dataset => dataset.putawayWaiting);
                                if (!source) return [];
                                const index = items[0].dataIndex;
                                return [
                                    'Putaway cage masuk (status sekarang):',
                                    'Sudah diletakkan: ' + source.putawayPlaced[index] + ' cage',
                                    'Masih menunggu: ' + source.putawayWaiting[index] + ' cage',
                                ];
                            },
                        },
                    },
                },
                scales: {
                    x: { grid: { display: false }, ticks: { maxRotation: 45, minRotation: 0, autoSkip: true, maxTicksLimit: 12 } },
                    y: { beginAtZero: true, title: { display: true, text: 'Jumlah' }, border: { display: false }, ticks: { precision: 0, maxTicksLimit: 6 } },
                },
            }
        JS);
    }
}
