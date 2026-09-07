<?php

namespace App\Services;

use App\CageStatus;
use App\Models\Cage;
use App\Models\Pick;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Scan Gate-Out (screen 16, prd.md §5.4 poin 5): verifikasi terakhir
 * sebelum cage boleh naik truk. Cage berstatus PICKED (habis diambil
 * sekali jalan) YANG UTAMA lewat sini -- cage yang habis lewat partial
 * pick (sisa terakhirnya habis) sudah langsung OUT saat pick terakhirnya
 * (lihat komentar App\Services\PartialPickService), jadi TIDAK perlu (dan
 * tidak akan bisa) discan ulang di sini.
 *
 * Review 2 R2 (2026-09-07, keputusan user -- opsi minimal): cage
 * berstatus PARTIAL (sisa cage-nya MASIH ada & tersimpan di gudang) JUGA
 * boleh gate-out, selama ada baris pick miliknya yang sudah di-scan
 * (picked_at terisi) tapi belum gate-out -- itu porsi yang benar-benar
 * naik truk sekarang, terpisah dari sisa cage yang masih di rak. Beda
 * dari kasus PICKED: untuk cage PARTIAL, status & lokasi cage TIDAK
 * diubah (cage tetap PARTIAL, tetap di lokasinya) karena stok sisanya
 * masih fisik ada di gudang -- hanya baris pick ini yang ditandai
 * gate-out. (Bukan opsi "scan per Surat Jalan" yang disarankan review
 * sebagai solusi penuh -- itu perubahan desain lebih besar, sengaja
 * ditunda, lihat PROGRESS.md.)
 */
class GateOutService
{
    /**
     * @throws \RuntimeException dengan message: 'not-found' | 'not-ready' |
     *                           'already-out'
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

            if (! in_array($cage->status, [CageStatus::PICKED, CageStatus::PARTIAL], true)) {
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

            // Cage PARTIAL: sisa stok masih fisik di gudang, jangan
            // disentuh status/lokasinya -- cuma baris pick ini yang selesai
            // gate-out. Cage PICKED: seluruh isi cage ini yang naik truk,
            // baru sekarang statusnya jadi OUT & lokasinya dikosongkan.
            if ($cage->status === CageStatus::PICKED) {
                $cage->update([
                    'status' => CageStatus::OUT,
                    'location_id' => null,
                ]);
            }

            ActivityLogger::record('outbound.gate_out', 'picks', $pick->id);

            // Review 2 Y2 (2026-09-07): lihat OutboundOrder::syncStatusFromPicks().
            $pick->outboundOrder?->syncStatusFromPicks();

            return $pick->fresh();
        });
    }
}
