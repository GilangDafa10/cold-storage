<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Pick;
use Closure;
use Illuminate\Database\DetectsConcurrencyErrors;
use Illuminate\Support\Facades\DB;
use Throwable;

class StockReservationService
{
    use DetectsConcurrencyErrors;

    /**
     * Semua mutasi reservasi/stok outbound mengambil lock customer TERLEBIH
     * DAHULU. Tidak memegang lock selama form/penimbangan/interaksi browser.
     * Callback harus membaca ulang record, dan tidak mengirim notifikasi.
     *
     * @template T
     *
     * @param  Closure(): T  $operation
     * @return T
     */
    public function run(int $customerId, Closure $operation): mixed
    {
        try {
            return DB::transaction(function () use ($customerId, $operation) {
                Customer::query()->whereKey($customerId)->lockForUpdate()->firstOrFail();

                return $operation();
            }, 3);
        } catch (Throwable $error) {
            if ($this->causedByConcurrencyError($error)) {
                throw new \RuntimeException('stock-busy', 0, $error);
            }

            throw $error;
        }
    }

    /**
     * Pada mutasi, panggil SETELAH run() memperoleh lock customer dan gunakan
     * current locking read, bukan SUM snapshot lama pada MySQL repeatable read.
     * Pembacaan batch menjaga query konstan terhadap jumlah cage.
     *
     * @param  array<int, int>  $cageIds
     * @return array<int, int>
     */
    public function pendingDus(array $cageIds, ?int $exceptPickId = null, bool $lock = false): array
    {
        if ($cageIds === []) {
            return [];
        }

        $query = Pick::query()->whereIn('cage_id', $cageIds)->whereNull('picked_at')
            ->when($exceptPickId !== null, fn ($query) => $query->whereKeyNot($exceptPickId))
            ->orderBy('id');

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->get(['id', 'cage_id', 'dus_rencana'])->groupBy('cage_id')
            ->map(fn ($picks) => (int) $picks->sum('dus_rencana'))->all();
    }

    /** Same customer lock and current read as carton reservations. */
    public function pendingKg(array $cageIds, ?int $exceptPickId = null, bool $lock = false): array
    {
        if ($cageIds === []) {
            return [];
        }
        $query = Pick::query()->whereIn('cage_id', $cageIds)->whereNull('picked_at')
            ->when($exceptPickId !== null, fn ($q) => $q->whereKeyNot($exceptPickId))->orderBy('id');
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->get(['id', 'cage_id', 'net_kg_rencana'])->groupBy('cage_id')
            ->map(fn ($picks) => round((float) $picks->sum('net_kg_rencana'), 2))->all();
    }
}
