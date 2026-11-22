<?php

namespace App\Services;

use App\CageStatus;
use App\Models\Cage;
use App\Models\InvoiceLine;
use App\Models\Pick;
use App\Models\User;
use App\UserRole;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class GateOutService
{
    /** Read-only check for the confirmation screen; execute() revalidates under locks. */
    public function preview(string $barcode, User $user): Pick
    {
        abort_unless($user->role->canScanGateOut(), 403);
        app(CageLookupService::class)->assertReceiptOpen($barcode);
        $asset = app(CageLookupService::class)->findAsset($barcode);
        $cage = Cage::where('receipt_number', $barcode)->first()
            ?? ($asset ? Cage::where('cage_asset_id', $asset->id)->latest('id')->first() : null);
        if (! $cage) {
            throw new \RuntimeException('not-found');
        }
        $pending = Pick::where('cage_id', $cage->id)->whereNotNull('picked_at')->whereNull('gateout_at')
            ->with(['cage.product', 'cage.customer', 'cage.cageAsset', 'outboundOrder'])->orderBy('picked_at')->limit(2)->get();
        if ($pending->isEmpty()) {
            throw new \RuntimeException($cage->status === CageStatus::OUT || Pick::where('cage_id', $cage->id)->whereNotNull('gateout_at')->exists() ? 'already-out' : 'not-ready');
        }
        if ($pending->count() > 1) {
            throw new \RuntimeException('ambiguous-pick');
        }
        if (! in_array($cage->status, [CageStatus::PICKED, CageStatus::PARTIAL, CageStatus::OUT], true)) {
            throw new \RuntimeException('not-ready');
        }
        app(StockEligibilityService::class)->assertNotExpired($cage, today()->toDateString());

        return $pending->first();
    }

    public function execute(string $barcode, User $user, ?Carbon $occurredAt = null, ?string $reason = null, ?int $pickId = null): Pick
    {
        abort_unless($user->role->canScanGateOut(), 403);
        if ($occurredAt !== null) {
            abort_unless($user->role->canRecordActualGateOut(), 403);
        }
        app(CageLookupService::class)->assertReceiptOpen($barcode);
        $asset = app(CageLookupService::class)->findAsset($barcode);
        $context = $pickId ? Pick::with('cage')->findOrFail($pickId)->cage : (Cage::where('receipt_number', $barcode)->first()
            ?? ($asset ? Cage::where('cage_asset_id', $asset->id)->latest('id')->first() : null));
        if (! $asset || ! $context || $context->cage_asset_id !== $asset->id || ! in_array($barcode, $context->scanCodes(), true)) {
            throw new \RuntimeException('not-found');
        }

        return app(StockReservationService::class)->run($context->customer_id, function () use ($context, $asset, $user, $occurredAt, $reason, $pickId) {
            $cage = Cage::whereKey($context->id)->lockForUpdate()->firstOrFail();
            if ($cage->customer_id !== $context->customer_id || $cage->cage_asset_id !== $asset->id) {
                throw new \RuntimeException('stock-context-changed');
            }
            $pending = Pick::where('cage_id', $cage->id)->whereNotNull('picked_at')->whereNull('gateout_at')->when($pickId, fn ($q) => $q->whereKey($pickId))->orderBy('picked_at')->lockForUpdate()->get();
            if ($pending->isEmpty()) {
                throw new \RuntimeException($cage->status === CageStatus::OUT || Pick::where('cage_id', $cage->id)->whereNotNull('gateout_at')->exists() ? 'already-out' : 'not-ready');
            }
            if ($pending->count() > 1) {
                throw new \RuntimeException('ambiguous-pick');
            }
            if (! in_array($cage->status, [CageStatus::PICKED, CageStatus::PARTIAL, CageStatus::OUT], true)) {
                throw new \RuntimeException('not-ready');
            }
            $pick = $pending->first();
            $actual = $occurredAt?->copy() ?? now();
            if ($actual->isFuture()) {
                throw ValidationException::withMessages(['actualExitAt' => 'Waktu keluar tidak boleh di masa depan. Gunakan waktu sekarang atau sebelumnya.']);
            }
            if ($actual->lt($pick->picked_at)) {
                throw ValidationException::withMessages(['actualExitAt' => 'Waktu keluar tidak boleh sebelum waktu pengambilan: '.$pick->picked_at->format('d/m/Y H:i:s').'.']);
            }
            if (($occurredAt !== null || $reason !== null) && (mb_strlen(trim($reason ?? '')) < 5 || mb_strlen($reason ?? '') > 1000)) {
                throw ValidationException::withMessages(['exitReason' => 'Isi alasan pencatatan terlambat minimal 5 dan maksimal 1000 karakter.']);
            }

            return $this->persistExit($pick, $cage, $user, $actual, $reason !== null ? trim($reason) : null, $occurredAt ? 'outbound.gate_out_late' : 'outbound.gate_out');
        });
    }

    /** Only called after the validated loading transaction has recorded its pick. */
    public function recordDockExit(Pick $context, User $user, Carbon $at): Pick
    {
        abort_unless($user->is_active && ($user->role === UserRole::FORKLIFT_DRIVER || $user->role->canAccessBackOffice()), 403);

        return app(StockReservationService::class)->run($context->cage->customer_id, function () use ($context, $user, $at) {
            $pick = Pick::with('outboundOrder')->lockForUpdate()->findOrFail($context->id);
            $cage = Cage::lockForUpdate()->findOrFail($pick->cage_id);
            if (! $pick->outboundOrder->dock_finalization || $pick->gateout_at || ! $pick->picked_at
                || (int) $pick->picked_by !== $user->id || ! $pick->picked_at->equalTo($at) || $at->isFuture()) {
                throw new \RuntimeException('invalid-loading-exit');
            }

            return $this->persistExit($pick, $cage, $user, $at, null, 'outbound.loading_dock');
        });
    }

    public function recordAdminWeighedExit(Pick $context, User $user): Pick
    {
        abort_unless($user->is_active && $user->role->canAccessBackOffice(), 403);

        return app(StockReservationService::class)->run($context->cage->customer_id, function () use ($context, $user) {
            $pick = Pick::with('outboundOrder')->lockForUpdate()->findOrFail($context->id);
            $cage = Cage::lockForUpdate()->findOrFail($pick->cage_id);
            if (! $pick->admin_weighed_at || ! $pick->picked_at || $pick->gateout_at || $pick->pda_device_id || ! $pick->outboundOrder->dock_finalization) {
                throw new \RuntimeException('invalid-loading-exit');
            }

            return $this->persistExit($pick, $cage, $user, now(), null, 'outbound.muat_admin');
        });
    }

    public function recordWeighedDockExit(Pick $context, User $user, Carbon $at): Pick
    {
        abort_unless($user->is_active && $user->role === UserRole::FORKLIFT_DRIVER && $user->forklift_zone === 'dock', 403);
        $pick = Pick::with('outboundOrder')->lockForUpdate()->findOrFail($context->id);
        $cage = Cage::lockForUpdate()->findOrFail($pick->cage_id);
        if (! $pick->outboundOrder->zoned_workflow || ! $pick->admin_weighed_at || $pick->gateout_at || $at->lt($pick->admin_weighed_at)) {
            throw new \RuntimeException('invalid-loading-exit');
        }

        return $this->persistExit($pick, $cage, $user, $at, null, 'outbound.loading_dock');
    }

    private function persistExit(Pick $pick, Cage $cage, User $user, Carbon $actual, ?string $reason, string $action): Pick
    {
        $review = InvoiceLine::where('cage_id', $cage->id)->where('jenis_baris', 'like', 'sewa_%')->where('periode_akhir', '>=', $actual->toDateString())->exists();
        app(StockEligibilityService::class)->assertNotExpired($cage, $actual->toDateString());
        $pick->update(['gateout_by' => $user->id, 'gateout_at' => $actual, 'gateout_recorded_at' => now(), 'gateout_reason' => $reason, 'gateout_invoice_review' => $review]);
        if ($cage->status === CageStatus::PICKED || ($cage->status === CageStatus::OUT && ($cage->jumlah_dus_sisa === null ? (float) $cage->net_kg === 0.0 : $cage->jumlah_dus_sisa === 0))) {
            $last = Pick::where('cage_id', $cage->id)->whereNotNull('gateout_at')->max('gateout_at');
            $cage->update(['status' => CageStatus::OUT, 'location_id' => null, 'in_transit_at' => null, 'tgl_keluar' => Carbon::parse($last)->toDateString()]);
        }
        ActivityLogger::record($action, 'picks', $pick->id);
        $pick->outboundOrder?->syncStatusFromPicks();

        return $pick->fresh();
    }
}
