<?php

namespace App\Services;

use App\CageStatus;
use App\Models\Cage;
use App\Models\Pick;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Eksekusi satu event Scan Pick terhadap satu cage (AGENTS-developer-B.md §4
 * poin 5-10) -- baik itu ambil penuh (habis sekaligus) maupun partial
 * (sisa ditimbang ulang). Ini invarian paling kritis di seluruh sistem B:
 *
 * - tgl_masuk, cage_id, barcode cage sisa TIDAK PERNAH berubah (poin 7).
 * - Kalau semua dus di cage terambil (baik langsung maupun lewat beberapa
 *   kali partial pick), status jadi OUT & lokasi kosong (poin 9, prd.md
 *   §5.4.1). TAPI: kalau cage sebelumnya STORED (belum pernah partial) dan
 *   pick INI langsung menghabiskannya, status jadi PICKED dulu (nunggu
 *   scan gate-out, RULES.md §7 & state diagram system-flow.md §7) --
 *   lokasi BARU kosong saat gate-out, bukan di sini. Beda dengan cage yang
 *   SUDAH PARTIAL lalu sisa terakhirnya habis di pick ini -- prd.md §5.4.1
 *   eksplisit bilang itu langsung OUT + lokasi kosong, tanpa lewat PICKED,
 *   jadi tanpa nunggu gate-out lagi untuk cage spesifik itu. Ini bukan
 *   salah tafsir -- system-flow.md §7 state diagram literally punya dua
 *   busur terpisah (STORED->PICKED dan PARTIAL->OUT) untuk dua skenario ini.
 * - Setiap pick (penuh maupun partial) wajib satu baris stock_movements
 *   tipe OUT sendiri -- dasar hitungan invoice per kg (poin 10, prd.md §5.6).
 */
class PartialPickService
{
    /**
     * @throws \RuntimeException dengan message: 'already-picked' |
     *                           'invalid-quantity' -- ditangkap & ditampilkan pemanggil
     *                           sebagai feedback merah, bukan exception mentah ke user.
     */
    public function execute(Pick $pick, int $dusAktual, ?float $grossBaruSisa, User $user): Pick
    {
        return DB::transaction(function () use ($pick, $dusAktual, $grossBaruSisa, $user) {
            $freshPick = Pick::where('id', $pick->id)->lockForUpdate()->firstOrFail();

            if ($freshPick->picked_at !== null) {
                throw new \RuntimeException('already-picked');
            }

            $cage = Cage::where('id', $freshPick->cage_id)->lockForUpdate()->first();

            if (! $cage) {
                throw new ModelNotFoundException;
            }

            if ($dusAktual < 1 || $dusAktual > $cage->jumlah_dus_sisa) {
                throw new \RuntimeException('invalid-quantity');
            }

            $sisaSetelahPick = $cage->jumlah_dus_sisa - $dusAktual;
            $habisTotal = $sisaSetelahPick === 0;
            $sebelumnyaPernahPartial = $cage->status === CageStatus::PARTIAL;

            if ($habisTotal) {
                // Ambil semuanya -- tidak perlu timbang ulang, net keluar =
                // sisa berat cage saat ini persis.
                $netKgKeluar = (float) $cage->net_kg;
                $grossSisa = null;
                $netSisa = null;
                $newStatus = $sebelumnyaPernahPartial ? CageStatus::OUT : CageStatus::PICKED;
                // prd.md §5.4.1: cage yang habis lewat partial langsung OUT
                // + lokasi kosong. Cage yang habis sekali ambil (PICKED)
                // TETAP di lokasinya sampai gate-out (prd.md §5.4 poin 5).
                $newLocationId = $newStatus === CageStatus::OUT ? null : $cage->location_id;
            } else {
                // Partial -- wajib ditimbang ulang (prd.md §5.4.1).
                if ($grossBaruSisa === null || $grossBaruSisa < 0) {
                    throw new \RuntimeException('invalid-quantity');
                }

                $netSisa = (new TareCalculatorService)->netWeight($grossBaruSisa, (float) $cage->tare_kg);
                $netKgKeluar = round((float) $cage->net_kg - $netSisa, 2);
                $grossSisa = $grossBaruSisa;
                $newStatus = CageStatus::PARTIAL;
                // Kembali ke lokasi semula -- literally tidak berubah.
                $newLocationId = $cage->location_id;
            }

            $freshPick->update([
                'dus_aktual' => $dusAktual,
                'net_kg_keluar' => $netKgKeluar,
                'gross_kg_sisa' => $grossSisa,
                'net_kg_sisa' => $netSisa,
                'picked_by' => $user->id,
                'picked_at' => now(),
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
                'tanggal' => now()->toDateString(),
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
