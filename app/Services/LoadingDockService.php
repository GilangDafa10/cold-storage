<?php

namespace App\Services;

use App\Models\Pick;
use App\Models\User;
use App\UserRole;
use Illuminate\Support\Carbon;

/** A validated loading scan records stock and physical exit in one transaction. */
class LoadingDockService
{
    public function execute(Pick $context, string $barcode, ?int $cartons, ?float $grossRemaining, ?float $kg, User $user, Carbon $at, array $pdaContext): Pick
    {
        abort_unless($user->is_active && ($user->role === UserRole::FORKLIFT_DRIVER || $user->role->canAccessBackOffice()), 403);

        return app(StockReservationService::class)->run($context->cage->customer_id, function () use ($context, $barcode, $cartons, $grossRemaining, $kg, $user, $at, $pdaContext) {
            $pick = Pick::with(['cage.cageAsset', 'outboundOrder'])->lockForUpdate()->findOrFail($context->id);
            if (! $pick->outboundOrder->dock_finalization) {
                throw new \RuntimeException('legacy-task');
            }
            app(CageLookupService::class)->assertReceiptOpen(trim($barcode));
            if (! in_array(trim($barcode), $pick->cage->scanCodes(), true)) {
                throw new \RuntimeException('wrong-cage');
            }
            if ($pick->isWeightOnly() && $grossRemaining !== null) {
                throw new \RuntimeException('invalid-weight');
            }
            if (! $pick->isWeightOnly() && ($cartons === null || $cartons > $pick->dus_rencana)) {
                throw new \RuntimeException('invalid-quantity');
            }
            if (Pick::where('cage_id', $pick->cage_id)->whereKeyNot($pick->id)->whereNotNull('picked_at')->whereNull('gateout_at')->exists()) {
                throw new \RuntimeException('legacy-exit-pending');
            }
            $result = $pick->isWeightOnly()
                ? app(PartialPickService::class)->executeWeight($pick, (float) $kg, $user, $pdaContext)
                : app(PartialPickService::class)->execute($pick, $cartons, $grossRemaining, $user, $pdaContext);

            return app(GateOutService::class)->recordDockExit($result, $user, $at);
        });
    }
}
