<?php

namespace App\Policies;

use App\Models\PricingType;
use App\Models\User;
use App\Policies\Concerns\AuthorizesByRole;

/**
 * Sama sensitivitasnya dengan Master Tarif (RateCardPolicy) — pricing type
 * langsung menentukan bagaimana customer ditagih, jadi Admin dikecualikan
 * sama seperti rate_cards (prd.md §4: "kecuali setting user & tarif").
 */
class PricingTypePolicy
{
    use AuthorizesByRole;

    protected function isAllowed(User $user): bool
    {
        return $user->role?->canManageUsersAndRates() ?? false;
    }

    public function restore(User $user, PricingType $pricingType): bool
    {
        return false;
    }

    public function forceDelete(User $user, PricingType $pricingType): bool
    {
        return false;
    }
}
