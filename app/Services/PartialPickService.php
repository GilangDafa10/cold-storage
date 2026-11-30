<?php

namespace App\Services;

use App\CageStatus;
use App\Models\Cage;
use App\Models\Pick;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Eksekusi satu event Scan Pick terhadap satu cage (AGENTS-developer-B.md §4
 * poin 5-10) -- baik itu ambil penuh (habis sekaligus) maupun partial
 * (sisa ditimbang ulang). Ini invarian paling kritis di seluruh sistem B:
 *
 * - tgl_masuk, cage_id, barcode cage sisa TIDAK PERNAH berubah (poin 7).
 * - Sisa habis, termasuk pengambilan terakhir setelah partial, menjadi PICKED.
 *   Status OUT dan tanggal keluar hanya dicatat saat gate-out dikonfirmasi.
 * - Setiap pick (penuh maupun partial) wajib satu baris stock_movements
 *   tipe OUT sendiri -- dasar hitungan invoice per kg (poin 10, prd.md §5.6).
 */
class PartialPickService
{
    /** Weight-only stock keeps cartons NULL in the pick, balance and movement. */
    public function executeWeight(Pick $pick, float $kg, User $user, ?array $pdaContext = null): Pick
    {
        return $this->execute($pick, null, null, $user, $pdaContext, $kg);
    }

    /**
     * @throws \RuntimeException dengan message: 'already-picked' |
     *                           'invalid-quantity' | 'stock-not-pickable' |
     *                           'invalid-weight' | 'remaining-weight-zero' |
     *                           'remaining-weight-not-reduced' |
     *                           'stock-reserved' | 'stock-expired' | 'stock-busy' | 'stock-context-changed'
     *                           -- ditangkap & ditampilkan pemanggil
     *                           sebagai feedback merah, bukan exception mentah ke user.
     */
    public function execute(Pick $pick, ?int $dusAktual, ?float $grossBaruSisa, User $user, ?array $pdaContext = null, ?float $netKgAktual = null, ?float $kgFromCartons = null): Pick
    {
        $context = Pick::query()->with('cage:id,customer_id')->find($pick->id);
        if (! $context) {
            throw new \RuntimeException('stock-context-changed');
        }
        if (! $context->cage) {
            throw new ModelNotFoundException;
        }
        $customerId = $context->cage->customer_id;

        return app(StockReservationService::class)->run($customerId, function () use ($pick, $dusAktual, $grossBaruSisa, $user, $customerId, $pdaContext, $netKgAktual, $kgFromCartons) {
            $freshPick = Pick::where('id', $pick->id)->lockForUpdate()->first();
            if (! $freshPick) {
                throw new \RuntimeException('stock-context-changed');
            }

            if ($freshPick->picked_at !== null) {
                throw new \RuntimeException('already-picked');
            }

            if ($freshPick->issues()->whereNull('resolved_at')->exists()) {
                throw new \RuntimeException('pick-reported');
            }

            if ($freshPick->pda_device_id !== null && (
                $freshPick->pda_device_id !== ($pdaContext['device_id'] ?? null)
                || $freshPick->pda_claim_token !== ($pdaContext['claim_token'] ?? null)
                || (int) $freshPick->pda_user_id !== $user->id
            )) {
                throw new \RuntimeException('pick-claimed');
            }
            $pickedAt = $pdaContext['occurred_at'] ?? now();

            $locationId = Cage::whereKey($freshPick->cage_id)->value('location_id');
            if ($locationId) {
                app(FloorLaneService::class)->lockLocations([$locationId]);
            }

            $cage = Cage::where('id', $freshPick->cage_id)->lockForUpdate()->first();

            if (! $cage) {
                throw new ModelNotFoundException;
            }

            if ($cage->customer_id !== $customerId) {
                throw new \RuntimeException('stock-context-changed');
            }

            if ($cage->return_pending_at || $cage->product?->is_temporary || ($cage->in_transit_at && ! ($pdaContext['allow_transit'] ?? false))) {
                throw new \RuntimeException('stock-not-pickable');
            }
            app(StockEligibilityService::class)->assertNotExpired($cage, $pickedAt->toDateString());

            // QC dapat mengubah status setelah pick list/layar scan dimuat.
            // Gunakan status terkini di bawah lock sebelum mengubah transaksi.
            if ($cage->stock_status !== 'Normal') {
                throw new \RuntimeException('stock-not-pickable');
            }
            $cage->loadMissing('location');
            if ($cage->location?->kolom !== null || ($freshPick->fifo_buried_required && $cage->location_id)) {
                $access = app(StackAccessibilityService::class);
                if (! $access->isAccessible($cage, $access->buildStacks(collect([$cage])))) {
                    throw new \RuntimeException('stock-inaccessible');
                }
            }

            if (! in_array($cage->status, [CageStatus::STORED, CageStatus::PARTIAL], true)) {
                throw new \RuntimeException('stock-not-pickable');
            }
            if ($freshPick->isWeightOnly()) {
                if ($cage->jumlah_dus_sisa !== null || $dusAktual !== null || $netKgAktual === null
                    || ! is_finite($netKgAktual) || $netKgAktual <= 0
                    || abs($netKgAktual - round($netKgAktual, 2)) > 0.000001) {
                    throw new \RuntimeException('invalid-quantity');
                }
                $netKgKeluar = round($netKgAktual, 2);
                if ($netKgKeluar > (float) $freshPick->net_kg_rencana || $netKgKeluar > (float) $cage->net_kg) {
                    throw new \RuntimeException('invalid-quantity');
                }
                $reservedKg = app(StockReservationService::class)->pendingKg([$cage->id], $freshPick->id, lock: true);
                if ($netKgKeluar > round((float) $cage->net_kg - ($reservedKg[$cage->id] ?? 0), 2)) {
                    throw new \RuntimeException('stock-reserved');
                }
                $netSisa = round((float) $cage->net_kg - $netKgKeluar, 2);
                $habisTotal = $netSisa === 0.0;
                $grossSisa = $habisTotal ? null : round($netSisa + (float) $cage->tare_kg, 2);
                $sisaSetelahPick = null;
                $newStatus = $habisTotal ? CageStatus::PICKED : CageStatus::PARTIAL;
                $newLocationId = $cage->location_id;
            } else {
                if ($cage->jumlah_dus_sisa === null || $dusAktual === null || $netKgAktual !== null) {
                    throw new \RuntimeException('invalid-quantity');
                }
                if ($dusAktual < ($kgFromCartons === null ? 1 : 0) || $dusAktual > $cage->jumlah_dus_sisa) {
                    throw new \RuntimeException('invalid-quantity');
                }

                $reserved = app(StockReservationService::class)->pendingDus([$cage->id], $freshPick->id, lock: true);
                if ($dusAktual > max(0, $cage->jumlah_dus_sisa - ($reserved[$cage->id] ?? 0))) {
                    throw new \RuntimeException('stock-reserved');
                }

                $sisaSetelahPick = $cage->jumlah_dus_sisa - $dusAktual;
                $habisTotal = $sisaSetelahPick === 0 && $kgFromCartons === null;
                if ($sisaSetelahPick === 0 && ! $habisTotal) {
                    // All boxes went out; the positive loose-weight balance is now tracked in kg only.
                    $sisaSetelahPick = null;
                }

                if ($habisTotal) {
                    // Ambil semuanya -- tidak perlu timbang ulang, net keluar =
                    // sisa berat cage saat ini persis.
                    $netKgKeluar = (float) $cage->net_kg;
                    $grossSisa = null;
                    $netSisa = null;
                    $newStatus = CageStatus::PICKED;
                    // Semua pengambilan menunggu konfirmasi fisik di pintu keluar.
                    $newLocationId = $cage->location_id;
                } else {
                    // Partial -- wajib ditimbang ulang (prd.md §5.4.1).
                    if ($grossBaruSisa === null || ! is_finite($grossBaruSisa) || $grossBaruSisa < 0) {
                        throw new \RuntimeException('invalid-weight');
                    }

                    $netSisa = (new TareCalculatorService)->netWeight($grossBaruSisa, (float) $cage->tare_kg);
                    // Masih ada dus di cage, jadi berat sisa DAN berat keluar
                    // harus positif pada presisi 0,01 kg. Bandingkan dengan
                    // net terkini di bawah lock, bukan berat saat inbound/scan.
                    if ($netSisa <= 0) {
                        throw new \RuntimeException('remaining-weight-zero');
                    }
                    if ($netSisa >= (float) $cage->net_kg) {
                        throw new \RuntimeException('remaining-weight-not-reduced');
                    }

                    $netKgKeluar = round((float) $cage->net_kg - $netSisa, 2);
                    if ($kgFromCartons !== null && (! in_array($cage->product?->outboundUnit(), ['kg', 'ton'], true)
                        || abs($netKgKeluar - $kgFromCartons) > .005)) {
                        throw new \RuntimeException('invalid-quantity');
                    }
                    if ($netKgKeluar <= 0) {
                        throw new \RuntimeException('remaining-weight-not-reduced');
                    }
                    $grossSisa = $grossBaruSisa;
                    $newStatus = CageStatus::PARTIAL;
                    // Kembali ke lokasi semula -- literally tidak berubah.
                    $newLocationId = $cage->location_id;
                }
            }

            $freshPick->update([
                'dus_aktual' => $dusAktual,
                'net_kg_keluar' => $netKgKeluar,
                'gross_kg_sisa' => $grossSisa,
                'net_kg_sisa' => $netSisa,
                'picked_by' => $user->id,
                'picked_at' => $pickedAt,
            ]);

            $cage->update([
                'jumlah_dus_sisa' => $sisaSetelahPick,
                'gross_kg' => $grossSisa ?? ($habisTotal ? 0 : $cage->gross_kg),
                'net_kg' => $netSisa ?? ($habisTotal ? 0 : $cage->net_kg),
                'status' => $newStatus,
                'location_id' => $newLocationId,
                // tgl_masuk SENGAJA tidak disentuh sama sekali -- invarian
                // paling penting di seluruh sistem (RULES.md §7 poin 2).
            ]);

            $movement = StockMovement::create([
                'cage_id' => $cage->id,
                'tipe' => 'OUT',
                'dus' => $dusAktual,
                'net_kg' => $netKgKeluar,
                'tanggal' => $pickedAt->toDateString(),
                'ref_type' => 'pick',
                'ref_id' => $freshPick->id,
                'user_id' => $user->id,
            ]);

            ActivityLogger::record('outbound.pick', 'stock_movements', $movement->id);

            // Review 2 Y2 (2026-09-07): lihat OutboundOrder::syncStatusFromPicks()
            // -- perlu dipanggil di sini juga (bukan cuma GateOutService)
            // karena cage yang habis lewat partial pick bisa langsung OUT
            // tanpa lewat gate-out sama sekali, jadi order itu bisa
            // "selesai" persis di titik ini.
            $freshPick->outboundOrder?->syncStatusFromPicks();

            return $freshPick->fresh();
        });
    }
}
