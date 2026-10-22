<?php

namespace App\Policies;

use App\Models\Cage;
use App\Models\User;
use App\Policies\Concerns\AuthorizesByRole;

/** Drawer actions keep the existing role access; stock guards live in CageManagementService. */
class CagePolicy
{
    use AuthorizesByRole;

    public function restore(User $user, Cage $cage): bool
    {
        return false;
    }

    public function forceDelete(User $user, Cage $cage): bool
    {
        return false;
    }
}
