<?php

namespace App\Services;

use App\FifoMode;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\Product;
use Carbon\CarbonInterface;

class FifoGroupingService
{
    public function effectiveMode(Customer $customer, Product $product): FifoMode
    {
        return $product->fifo_mode ?? $customer->fifo_mode ?? FifoMode::CALENDAR_WEEK;
    }

    /** @return array{mode: FifoMode, key: string, label: string, order: string} */
    public function metadata(Cage $cage, ?FifoMode $mode = null): array
    {
        $cage->loadMissing(['customer', 'product', 'inboundOrder']);
        $mode ??= $this->effectiveMode($cage->customer, $cage->product);
        $date = $cage->tgl_masuk;

        if ($mode === FifoMode::FEFO) {
            $expiry = $cage->expiry_date;

            return [
                'mode' => $mode,
                'key' => $expiry ? 'expiry:'.$expiry->format('Y-m-d') : 'expiry:none',
                'label' => $expiry ? 'FEFO — Expiry '.$this->dateLabel($expiry) : 'FEFO — Tanpa Expiry',
                'order' => $expiry ? '0:'.$expiry->format('Y-m-d') : '1:9999-12-31',
            ];
        }

        if (! $date) {
            return ['mode' => $mode, 'key' => 'date:none', 'label' => 'Tanggal Masuk Tidak Tersedia', 'order' => '9:9999-12-31'];
        }

        return match ($mode) {
            FifoMode::STRICT => [
                'mode' => $mode,
                'key' => 'date:'.$date->format('Y-m-d'),
                'label' => $this->dateLabel($date),
                'order' => '0:'.$date->format('Y-m-d'),
            ],
            FifoMode::INBOUND_ORDER => [
                'mode' => $mode,
                'key' => 'inbound:'.($cage->inbound_id ?? 'none'),
                'label' => $cage->inboundOrder?->no ?? 'Inbound #'.($cage->inbound_id ?? '—'),
                'order' => '0:'.($cage->inboundOrder?->tanggal?->format('Y-m-d') ?? $date->format('Y-m-d')).':'.str_pad((string) ($cage->inbound_id ?? 0), 12, '0', STR_PAD_LEFT),
            ],
            FifoMode::CALENDAR_WEEK => $this->weekMetadata($date, $mode),
            FifoMode::CALENDAR_MONTH => [
                'mode' => $mode,
                'key' => 'month:'.$date->format('Y-m'),
                'label' => ucfirst($date->translatedFormat('F Y')),
                'order' => '0:'.$date->format('Y-m'),
            ],
            FifoMode::FEFO => throw new \LogicException('FEFO handled above.'),
        };
    }

    /** @return array{fifo_mode_snapshot: string, fifo_group_key: string, fifo_group_label: string} */
    public function snapshot(Cage $cage, ?FifoMode $mode = null): array
    {
        $metadata = $this->metadata($cage, $mode);

        return [
            'fifo_mode_snapshot' => $metadata['mode']->value,
            'fifo_group_key' => $metadata['key'],
            'fifo_group_label' => $metadata['label'],
        ];
    }

    /** @return array{mode: FifoMode, key: string, label: string, order: string} */
    private function weekMetadata(CarbonInterface $date, FifoMode $mode): array
    {
        $start = $date->copy()->startOfWeek(CarbonInterface::MONDAY);
        $end = $date->copy()->endOfWeek(CarbonInterface::SUNDAY);
        $sameMonth = $start->format('Y-m') === $end->format('Y-m');
        $range = $sameMonth
            ? $start->format('j').'–'.$end->translatedFormat('j F Y')
            : $start->translatedFormat('j F Y').'–'.$end->translatedFormat('j F Y');

        return [
            'mode' => $mode,
            'key' => 'week:'.$date->isoWeekYear().'-'.str_pad((string) $date->isoWeek(), 2, '0', STR_PAD_LEFT),
            'label' => 'Minggu '.$date->isoWeek().', '.$range,
            'order' => '0:'.$start->format('Y-m-d'),
        ];
    }

    private function dateLabel(CarbonInterface $date): string
    {
        return $date->translatedFormat('j F Y');
    }
}
