<?php

namespace App\Services;

use App\CageStatus;
use App\Models\Cage;
use App\Models\Pick;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;

/**
 * Scan Gate-Out (screen 16, prd.md §5.4 poin 5): verifikasi terakhir
 * sebelum cage boleh naik truk. Cuma cage berstatus PICKED yang boleh lewat
 * sini -- cage yang habis lewat partial pick sudah langsung OUT saat
 * pick terakhirnya (lihat komentar App\Services\PartialPickService), jadi
 * TIDAK perlu (dan tidak akan bisa) discan ulang di sini.
 */
class GateOutService
{
    /**
     * @throws \RuntimeException dengan message: 'not-found' | 'not-ready' |
     *         'already-out'
     */
    public function execute(string $barcode, User $user): Pick
    {
        return DB::transaction(function () use ($barcode, $user) {
            $cage = Cage::where('barcode', $barcode)->orWhere('cage_id', $barcode)->lockForUpdate()->first();

            if (! $cage) {
                throw new \RuntimeException('not-found');
            }

            if ($cage->status === CageStatus::OUT) {
                throw new \RuntimeException('already-out');
            }

            if ($cage->status !== CageStatus::PICKED) {
                throw new \RuntimeException('not-ready');
            }

            $pick = Pick::where('cage_id', $cage->id)
                ->whereNotNull('picked_at')
                ->whereNull('gateout_at')
                ->lockForUpdate()
                ->latest('picked_at')
                ->first();

            if (! $pick) {
                throw new \RuntimeException('not-ready');
            }

            $pick->update([
                'gateout_by' => $user->id,
                'gateout_at' => now(),
            ]);

            $cage->update([
                'status' => CageStatus::OUT,
                'location_id' => null,
            ]);

            ActivityLogger::record('outbound.gate_out', 'picks', $pick->id);

            return $pick->fresh();
        });
    }
}
