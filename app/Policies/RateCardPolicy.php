<?php

namespace App\Policies;

use App\Models\RateCard;
use App\Models\User;
use App\Policies\Concerns\AuthorizesByRole;

/**
 * Master Tarif — Admin dikecualikan secara eksplisit di prd.md §4
 * ("kecuali setting user & tarif"), cuma Supervisor.
 */
class RateCardPolicy
{
    use AuthorizesByRole;

    protected function isAllowed(User $user): bool
    {
        return $user->role?->canManageUsersAndRates() ?? false;
    }

    public function restore(User $user, RateCard $rateCard): bool
    {
        return false;
    }

    public function forceDelete(User $user, RateCard $rateCard): bool
    {
        return false;
    }
}
