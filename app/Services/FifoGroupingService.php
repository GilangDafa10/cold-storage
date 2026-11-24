<?php

namespace App\Services;

use App\FifoMode;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Setting;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class FifoGroupingService
{
    public function effectiveMode(Customer $customer, Product $product): FifoMode
    {
        return $product->fifo_mode ?? $customer->fifo_mode ?? FifoMode::ARRIVAL_WINDOW;
    }

    /** @return array{mode: FifoMode, key: string, label: string, group_order: string, order: string} */
    public function metadata(Cage $cage, ?FifoMode $mode = null): array
    {
        return $this->metadataFor(collect([$cage]), $mode)[$cage->id];
    }

    /** Resolve the configured groups once per customer/SKU, then rank by expiry for picking. */
    public function metadataFor(Collection $cages, ?FifoMode $mode = null): array
    {
        $windows = [];
        $metadata = [];
        foreach ($cages as $cage) {
            $cage->loadMissing(['customer', 'product', 'inboundOrder']);
            $effectiveMode = $mode ?? $this->effectiveMode($cage->customer, $cage->product);
            if ($effectiveMode === FifoMode::ARRIVAL_WINDOW && $cage->tgl_masuk) {
                $scope = $cage->customer_id.':'.$cage->product_id;
                $windows[$scope] ??= $this->arrivalWindows($cage->customer_id, $cage->product_id);
                $metadata[$cage->id] = $windows[$scope][$cage->tgl_masuk->toDateString()];
            } else {
                $metadata[$cage->id] = $this->fixedMetadata($cage, $effectiveMode);
            }

            // Manual overrides also check the original group so an earlier expiry
            // cannot bypass the Supervisor permission for a newer FIFO group.
            $expiry = $cage->expiry_date;
            $metadata[$cage->id]['group_order'] = $metadata[$cage->id]['order'];
            $metadata[$cage->id]['order'] = ($expiry ? '0:'.$expiry->toDateString() : '1').':'.$metadata[$cage->id]['order'];
        }

        return $metadata;
    }

    private function arrivalWindows(int $customerId, int $productId): array
    {
        $days = Setting::fifoToleranceDays();
        // Retain arrival anchors even after a cage is picked, held or OUT. Otherwise
        // the remaining cages would change groups as the oldest balance disappears.
        $dates = Cage::where('customer_id', $customerId)->where('product_id', $productId)
            ->whereNotNull('tgl_masuk')->select('tgl_masuk')->distinct()->orderBy('tgl_masuk')->get();
        $windows = [];
        $start = $end = null;
        foreach ($dates as $arrival) {
            $date = $arrival->tgl_masuk;
            if ($start === null || $date->gt($end)) {
                $start = $date->copy()->startOfDay();
                $end = $start->copy()->addDays($days - 1)->endOfDay();
            }
            $windows[$date->toDateString()] = [
                'mode' => FifoMode::ARRIVAL_WINDOW,
                'key' => 'arrival:'.$start->toDateString().':'.$days,
                'label' => 'Kedatangan '.$this->dateLabel($start).' – '.$this->dateLabel($end),
                'order' => '0:'.$start->toDateString(),
            ];
        }

        return $windows;
    }

    private function fixedMetadata(Cage $cage, FifoMode $mode): array
    {
        $cage->loadMissing(['customer', 'product', 'inboundOrder']);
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
            FifoMode::ARRIVAL_WINDOW => throw new \LogicException('Arrival window handled above.'),
        };
    }

    /** @return array{fifo_mode_snapshot: string, fifo_group_key: string, fifo_group_label: string} */
    public function snapshot(Cage $cage, ?FifoMode $mode = null): array
    {
        return $this->snapshotFromMetadata($this->metadata($cage, $mode));
    }

    public function snapshotFromMetadata(array $metadata): array
    {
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
