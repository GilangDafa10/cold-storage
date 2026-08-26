<?php

namespace App\Policies;

use App\Models\User;
use App\Policies\Concerns\AuthorizesByRole;

/**
 * Master User — Admin dikecualikan secara eksplisit di prd.md §4
 * ("kecuali setting user & tarif"), cuma Supervisor.
 */
class UserPolicy
{
    use AuthorizesByRole;

    protected function isAllowed(User $user): bool
    {
        return $user->role?->canManageUsersAndRates() ?? false;
    }

    public function restore(User $user, User $model): bool
    {
        return false;
    }

    public function forceDelete(User $user, User $model): bool
    {
        return false;
    }
}
