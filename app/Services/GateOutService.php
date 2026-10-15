<?php

namespace App\Services;

use App\CageStatus;
use App\Models\Cage;
use App\Models\Pick;
use App\Models\User;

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
     *                           'already-out' | 'stock-expired' | 'stock-busy' | 'stock-context-changed'
     */
    public function execute(string $barcode, User $user): Pick
    {
        $asset = app(CageLookupService::class)->findAsset($barcode);
        $context = $asset ? Cage::where('cage_asset_id', $asset->id)->latest('id')->first(['id', 'customer_id']) : null;
        if (! $context) {
            throw new \RuntimeException('not-found');
        }

        return app(StockReservationService::class)->run($context->customer_id, function () use ($asset, $context, $user) {
            // Revisi P0 Item 1 (2026-09-22): resolve asset dulu (identitas
            // permanen), baru cari isi TERBARUNYA (siklus saat ini) DENGAN
            // lock -- lockForUpdate() harus tetap di baris `cages` (bukan
            // `cage_assets`), itu yang statusnya berubah di method ini,
            // bukan asetnya. SENGAJA TIDAK difilter whereNotIn(OUT): kalau
            // difilter, scan KEDUA pada cage yang barusan gate-out (status
            // sudah OUT) tidak akan menemukan baris cage-nya sama sekali
            // (bukan cuma cage OUT yang tersaring, TIDAK ADA cage lain buat
            // asset ini yang aktif untuk ditemukan sebagai gantinya) --
            // jatuh ke 'not-found' ("barcode tidak ditemukan") alih-alih
            // 'already-out' di bawah. Karena Penimbangan menjamin satu asset
            // cuma punya SATU cage aktif sekaligus (lihat isAvailable()),
            // baris TERBARU untuk asset ini SELALU siklus yang sedang
            // relevan, aktif maupun baru saja OUT.
            $cage = $asset
                ? Cage::where('cage_asset_id', $asset->id)->lockForUpdate()->latest('id')->first()
                : null;

            if (! $cage) {
                throw new \RuntimeException('not-found');
            }

            if ($cage->id !== $context->id || $cage->customer_id !== $context->customer_id) {
                throw new \RuntimeException('stock-context-changed');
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
                // Review 3 P8 (2026-09-08): pesan salah pas cage PARTIAL
                // di-scan dobel di gate-out -- beda dari cage PICKED
                // (status-nya sendiri langsung jadi OUT di baris di bawah,
                // jadi double-scan kena 'already-out' lewat pengecekan
                // status paling atas), cage PARTIAL status-nya SENGAJA
                // TIDAK PERNAH berubah jadi OUT (lihat komentar class ini
                // & PartialPickService -- sisa stoknya masih fisik di
                // gudang, cuma baris pick INI yang selesai gate-out).
                // Akibatnya kalau cage PARTIAL yang pick-nya SUDAH
                // gate-out di-scan LAGI, query di atas (cari pick yang
                // BELUM gate-out) kosong -- sebelum fix ini langsung
                // dianggap 'not-ready' ("belum dipick sepenuhnya, atau
                // statusnya tidak sesuai"), padahal alasan sebenarnya
                // cage ini SUDAH gate-out barusan (scan dobel), sistem
                // sudah PUNYA pesan yang benar untuk itu ('already-out'),
                // cuma tidak pernah dicek buat kasus PARTIAL. Petugas gate
                // yang baca "belum dipick sepenuhnya" akan salah paham ada
                // masalah pick list, telepon admin padahal tidak ada yang
                // salah.
                $alreadyGatedOutPick = Pick::where('cage_id', $cage->id)
                    ->whereNotNull('picked_at')
                    ->whereNotNull('gateout_at')
                    ->latest('gateout_at')
                    ->first();

                throw new \RuntimeException($alreadyGatedOutPick ? 'already-out' : 'not-ready');
            }

            app(StockEligibilityService::class)->assertNotExpired($cage);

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
