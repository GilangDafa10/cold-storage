<?php

namespace App\Services;

use App\Models\Cage;
use App\Models\Pick;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/** Admin weighing is separate from loading. Each movement is recorded only once. */
class AdminDockService
{
    public function weigh(Pick $context, int|float $cartons, float $grossRemaining, string $barcode, ?string $reason, User $user, ?float $kgFromCartons = null): Pick
    {
        abort_unless($user->is_active && $user->role->canAccessBackOffice(), 403);

        return app(StockReservationService::class)->run($context->cage->customer_id, function () use ($context, $cartons, $grossRemaining, $barcode, $reason, $user, $kgFromCartons) {
            $pick = Pick::with(['cage.cageAsset', 'outboundOrder'])->lockForUpdate()->findOrFail($context->id);
            $cage = Cage::lockForUpdate()->findOrFail($pick->cage_id);
            $this->assertUnclaimed($pick);
            if ($pick->picked_at || ! $pick->outboundOrder->dock_finalization || $pick->outboundOrder->status !== 'proses') {
                $this->reject('Tugas ini tidak dapat ditimbang sebagian. Perbarui daftar tugas.');
            }
            app(CageLookupService::class)->assertReceiptOpen(trim($barcode));
            if (! in_array(trim($barcode), $pick->cage->scanCodes(), true)) {
                $this->reject('Barcode cage tidak sesuai dengan tugas yang dipilih.', 'barcode');
            }
            $weightOnly = $pick->isWeightOnly();
            $remaining = $weightOnly ? (float) $cage->net_kg : $cage->jumlah_dus_sisa;
            // For a sale by kg from boxed stock, track the actual cartons separately (including loose goods).
            if ($kgFromCartons !== null && ($weightOnly || ! in_array($cage->product?->outboundUnit(), ['kg', 'ton'], true)
                || ! is_finite($kgFromCartons) || $kgFromCartons <= 0 || $kgFromCartons >= (float) $cage->net_kg
                || abs($kgFromCartons - (float) $pick->net_kg_rencana) > .005)) {
                $this->reject('Jumlah kg harus mengikuti rencana dan menyisakan barang pada cage.', 'amount');
            }
            $outsideBalance = $kgFromCartons !== null
                ? $cartons < 0 || $cartons > $remaining
                : $cartons <= 0 || $cartons >= $remaining;
            if ($outsideBalance || $cartons > $pick->plannedQuantity() || (! $weightOnly && floor($cartons) !== (float) $cartons)) {
                $this->reject('Jumlah diambil harus dalam rencana dan menyisakan dus pada cage.', 'cartons');
            }
            if (! is_finite($grossRemaining) || $grossRemaining <= (float) $cage->tare_kg || $grossRemaining >= (float) $cage->gross_kg) {
                $this->reject('Berat kotor sisa harus lebih besar dari tare dan lebih kecil dari berat kotor cage sekarang.', 'gross_remaining');
            }
            $expected = $kgFromCartons ?? ($weightOnly ? $cartons : (float) $cage->net_kg * $cartons / $cage->jumlah_dus_sisa);
            $actual = (float) $cage->net_kg - ($grossRemaining - (float) $cage->tare_kg);
            if (($weightOnly || $kgFromCartons !== null) && abs($actual - $expected) > .005) {
                $this->reject('Jumlah kg diambil harus sama dengan selisih berat cage sebelum dan sesudah timbang.', 'cartons');
            }
            $expectedRemaining = (float) $cage->net_kg - $expected;
            $actualRemaining = $grossRemaining - (float) $cage->tare_kg;
            $tolerance = Setting::partialWeightTolerancePercent();
            if (! $weightOnly && $kgFromCartons === null && abs($actualRemaining - $expectedRemaining) > $expectedRemaining * $tolerance / 100 + .005
                && mb_strlen(trim($reason ?? '')) < 5) {
                $this->reject('Berat sisa menyimpang lebih dari '.number_format($tolerance, 2, ',', '.').'% perkiraan proporsi dus sisa. Periksa timbangan, lalu isi alasan minimal 5 karakter jika hasil benar.', 'reason');
            }
            if ($pick->cage->picks()->whereKeyNot($pick->id)->whereNull('picked_at')->whereNotNull('pda_device_id')->exists()) {
                $this->reject('Ada tugas lain pada cage yang masih dikunci PDA. Selesaikan dengan operator dahulu.');
            }
            if ($pick->cage->picks()->whereKeyNot($pick->id)->whereNotNull('picked_at')->whereNull('gateout_at')->exists()) {
                $this->reject('Masih ada pengambilan cage ini yang belum dikonfirmasi muat.');
            }
            if ($pick->outboundOrder->zoned_workflow && ! $pick->room_prepared_at) {
                $this->reject('Menunggu cage disiapkan Forklift Kamar.');
            }
            if (! $cage->location_id && ! ($pick->room_prepared_at && $cage->planned_location_id)) {
                $this->reject('Lokasi asal cage tidak tersedia. Periksa data lokasi.');
            }
            $source = $cage->location_id ?? $cage->planned_location_id;
            $sourceCode = $cage->location?->kode ?? $pick->source_location_code;
            $transit = ['allow_transit' => (bool) ($pick->outboundOrder->zoned_workflow && $pick->room_prepared_at)];
            $result = $weightOnly
                ? app(PartialPickService::class)->executeWeight($pick, $cartons, $user, $transit)
                : app(PartialPickService::class)->execute($pick, (int) $cartons, $grossRemaining, $user, $transit, kgFromCartons: $kgFromCartons);
            $result->update(['admin_weighed_at' => $result->picked_at, 'weight_variance_reason' => filled($reason) ? trim($reason) : null,
                'source_location_code' => $sourceCode]);
            $cage->refresh()->update(['return_pending_at' => now(), 'in_transit_at' => null, 'planned_location_id' => $source,
                'planned_location_code' => $sourceCode, 'location_id' => null, 'stack_position' => null]);
            $destination = app(LocationSuggestionService::class)->suggest($cage->fresh());
            if ($destination) {
                $lanes = app(FloorLaneService::class);
                $lanes->lockLocations([$destination->id]);
                // A reservation or a newly freed rear level can invalidate the destination while waiting.
                if (! $lanes->acceptsLaneContents($destination, $cage)
                    || $lanes->needsRearPlacement($destination, $cage)
                    || app(LocationSuggestionService::class)->suggest($cage->fresh())?->id !== $destination->id) {
                    $destination = null;
                }
            }
            $cage->update(['planned_location_id' => $destination?->id, 'planned_location_code' => $destination?->kode]);
            $cage->increment('label_revision');
            ActivityLogger::record('outbound.timbang_admin', 'picks', $pick->id, ['gross_remaining' => $grossRemaining,
                'expected_kg' => round($expected, 2), 'actual_kg' => round($actual, 2), 'reason' => $reason,
                'expected_remaining_kg' => round($expectedRemaining, 2), 'actual_remaining_kg' => round($actualRemaining, 2), 'remaining_tolerance_percent' => $tolerance,
                'receipt_number' => $cage->receipt_number, 'label_revision' => $cage->label_revision]);
            ActivityLogger::record('outbound.kembali_kamar', 'cages', $cage->id, ['location_code' => $destination?->kode,
                'source_location_code' => $sourceCode]);

            return $result->fresh();
        });
    }

    public function load(Pick $context, string $identifier, User $user): Pick
    {
        abort_unless($user->is_active && $user->role->canAccessBackOffice(), 403);

        return app(StockReservationService::class)->run($context->cage->customer_id, function () use ($context, $identifier, $user) {
            $pick = Pick::with(['cage.cageAsset', 'outboundOrder'])->lockForUpdate()->findOrFail($context->id);
            $this->assertUnclaimed($pick);
            if ($pick->gateout_at) {
                $this->reject('Tugas sudah dikonfirmasi muat. Tidak ada stok yang dikurangi lagi.');
            }
            if (! $pick->outboundOrder->dock_finalization || $pick->outboundOrder->status !== 'proses') {
                $this->reject('Gunakan rekonsiliasi untuk transaksi lama.');
            }
            if ($pick->admin_weighed_at) {
                if (trim($identifier) !== $pick->outboundOrder->no) {
                    $this->reject('Pindai atau ketik nomor order untuk barang yang keluar tanpa cage.', 'identifier');
                }

                return app(GateOutService::class)->recordAdminWeighedExit($pick, $user);
            }
            if ($pick->outboundOrder->zoned_workflow && ! $pick->room_prepared_at) {
                $this->reject('Menunggu cage disiapkan Forklift Kamar.');
            }
            $full = $pick->isWeightOnly() ? abs((float) $pick->net_kg_rencana - (float) $pick->cage->net_kg) < .005
                : $pick->dus_rencana === $pick->cage->jumlah_dus_sisa;
            if (! $full) {
                $this->reject('Tugas sebagian harus ditimbang terlebih dahulu di timbangan.');
            }
            $at = now()->startOfSecond();

            return app(LoadingDockService::class)->execute($pick, trim($identifier), $pick->isWeightOnly() ? null : $pick->dus_rencana, null, $pick->isWeightOnly() ? (float) $pick->net_kg_rencana : null, $user, $at, ['occurred_at' => $at, 'allow_transit' => (bool) ($pick->outboundOrder->zoned_workflow && $pick->room_prepared_at)]);
        });
    }

    private function assertUnclaimed(Pick $pick): void
    {
        if ($pick->pda_device_id) {
            $this->reject('Tugas masih dikunci operator PDA. Hubungi operator sebelum memproses di Admin.');
        }
        if ($pick->issues()->whereNull('resolved_at')->exists()) {
            $this->reject('Selesaikan kendala tugas terlebih dahulu.');
        }
    }

    private function reject(string $message, string $field = 'identifier'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
