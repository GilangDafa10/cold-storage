<?php

namespace App\Policies;

use App\Models\OutboundOrder;
use App\Models\User;
use App\Policies\Concerns\AuthorizesByRole;

class OutboundOrderPolicy
{
    use AuthorizesByRole;

    public function delete(User $user, OutboundOrder $outboundOrder): bool
    {
        return $user->role?->canDelete() && ! $outboundOrder->hasConfirmedPicks();
    }

    public function restore(User $user, OutboundOrder $outboundOrder): bool
    {
        return false;
    }

    public function forceDelete(User $user, OutboundOrder $outboundOrder): bool
    {
        return false;
    }
}
