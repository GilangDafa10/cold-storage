<?php

namespace App\Services;

use App\CageStatus;
use App\Exceptions\ExpiredStockException;
use App\Models\Cage;
use Illuminate\Database\Eloquent\Builder;

class StockEligibilityService
{
    public const REPORT_DEFINITION = 'Saldo fisik tercatat adalah saldo sistem setelah pengambilan, bukan sensus barang menunggu keluar. Bebas reservasi = saldo dikurangi pick pending, tanpa menilai kondisi atau expiry. Syarat dasar auto-pick: STORED/PARTIAL, Normal, belum kedaluwarsa, dan bebas reservasi. Urutan FIFO dan akses tumpukan tetap menentukan pilihan akhir. Tanggal expiry kosong berarti tidak tercatat, bukan jaminan mutu.';

    public function isExpired(Cage $cage, ?string $onDate = null): bool
    {
        return $cage->expiry_date !== null && $cage->expiry_date->toDateString() < ($onDate ?? today()->toDateString());
    }

    public function excludeExpired(Builder $query, ?string $onDate = null): Builder
    {
        $onDate ??= today()->toDateString();

        return $query->where(fn (Builder $q) => $q->whereNull('expiry_date')->orWhere('expiry_date', '>=', $onDate));
    }

    public function expiryLabel(Cage $cage, ?string $onDate = null): string
    {
        return $cage->expiry_date === null ? 'Tanggal tidak tercatat'
            : ($this->isExpired($cage, $onDate) ? 'Kedaluwarsa' : 'Belum lewat');
    }

    public function expiredMessage(Cage $cage): string
    {
        return "Cage {$cage->cage_id} kedaluwarsa pada {$cage->expiry_date?->format('d/m/Y')}. Pengambilan dan keluar gudang dilarang, termasuk melalui override. Hubungi admin untuk meninjau pick list; transaksi yang sudah tercatat tidak dibatalkan otomatis.";
    }

    /** Call only with the current cage, after acquiring the stock transaction lock. */
    public function assertNotExpired(Cage $cage, ?string $onDate = null): void
    {
        if ($this->isExpired($cage, $onDate)) {
            throw new ExpiredStockException($this->expiredMessage($cage));
        }
    }

    /** Eligibility at confirmation; the reservation check remains in the locked operation. */
    public function pickBlockReason(Cage $cage, bool $requireStackAccess = false, ?array $stacks = null): ?string
    {
        if ($cage->product?->is_temporary) {
            return 'SKU belum diketahui. Minta Admin melengkapi SKU sebelum pengambilan.';
        }
        if ($cage->return_pending_at || $cage->in_transit_at) {
            return 'Sisa cage masih menunggu peletakan kembali.';
        }
        if ($this->isExpired($cage)) {
            return $this->expiredMessage($cage);
        }
        if ($cage->stock_status !== 'Normal') {
            return 'Pengambilan ditolak karena stok cage tidak berstatus Normal (Hold/Damaged). Hubungi admin untuk meninjau pick list.';
        }
        if (! in_array($cage->status, [CageStatus::STORED, CageStatus::PARTIAL], true)
            || ($cage->jumlah_dus_sisa === null ? (float) $cage->net_kg <= 0 : $cage->jumlah_dus_sisa <= 0)) {
            return 'Cage tidak lagi memiliki saldo yang dapat diambil. Pindai ulang dan hubungi admin untuk meninjau pick list.';
        }
        $cage->loadMissing('location');
        if ($cage->location?->kolom !== null || ($requireStackAccess && $cage->location_id)) {
            $access = app(StackAccessibilityService::class);
            $stacks ??= $access->buildStacks(collect([$cage]));
            if (! $access->isAccessible($cage, $stacks)) {
                $blocker = $access->blocker($cage, $stacks);
                if ($blocker && $blocker->location_id !== $cage->location_id) {
                    return "Cage terhalang petak depan {$blocker->location->kode}. Kosongkan petak depan pada lajur ini terlebih dahulu.";
                }

                return 'Cage terhalang tumpukan atau petak depan. Kosongkan jalur dan pindahkan cage penghalang melalui Pindah Lokasi.';
            }
        }

        return null;
    }

    /**
     * No per-row query when callers preload withAllocatedDus(). A fallback is
     * loaded once on the model, so multiple metrics do not query repeatedly.
     *
     * @return array{physical_dus:int, reserved_dus:int, unreserved_dus:int, auto_pickable_dus:int, excess_reserved_dus:int}
     */
    public function quantities(Cage $cage, ?string $onDate = null): array
    {
        if ($cage->jumlah_dus_sisa === null) {
            if (! array_key_exists('allocated_kg', $cage->getAttributes())) {
                $cage->loadSum(['picks as allocated_kg' => fn ($q) => $q->whereNull('picked_at')], 'net_kg_rencana');
            }
            $physical = max(0, (float) $cage->net_kg);
            $reserved = max(0, (float) $cage->allocated_kg);
            $free = round(max(0, $physical - $reserved), 2);
            $eligible = in_array($cage->status, [CageStatus::STORED, CageStatus::PARTIAL], true)
                && $cage->stock_status === 'Normal' && ! $cage->return_pending_at && ! $cage->in_transit_at && ! $cage->product?->is_temporary && ! $this->isExpired($cage, $onDate);

            return [
                'physical_dus' => null, 'reserved_dus' => null, 'unreserved_dus' => null,
                'auto_pickable_dus' => null, 'excess_reserved_dus' => null,
                'physical_kg' => $physical, 'reserved_kg' => $reserved, 'unreserved_kg' => $free,
                'auto_pickable_kg' => $eligible ? $free : 0.0,
                'excess_reserved_kg' => round(max(0, $reserved - $physical), 2),
            ];
        }
        if (! array_key_exists('allocated_dus', $cage->getAttributes())) {
            $cage->loadSum(['picks as allocated_dus' => fn ($q) => $q->whereNull('picked_at')], 'dus_rencana');
        }
        $physical = max(0, (int) $cage->jumlah_dus_sisa);
        $reserved = max(0, (int) $cage->allocated_dus);
        $free = max(0, $physical - $reserved);
        $eligible = in_array($cage->status, [CageStatus::STORED, CageStatus::PARTIAL], true)
            && $cage->stock_status === 'Normal' && ! $cage->return_pending_at && ! $cage->in_transit_at && ! $cage->product?->is_temporary && ! $this->isExpired($cage, $onDate);

        return [
            'physical_dus' => $physical,
            'reserved_dus' => $reserved,
            'unreserved_dus' => $free,
            'auto_pickable_dus' => $eligible ? $free : 0,
            'excess_reserved_dus' => max(0, $reserved - $physical),
        ];
    }
}
