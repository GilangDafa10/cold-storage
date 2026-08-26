<?php

namespace App\Policies;

use App\Models\Location;
use App\Models\User;
use App\Policies\Concerns\AuthorizesByRole;

class LocationPolicy
{
    use AuthorizesByRole;

    public function restore(User $user, Location $location): bool
    {
        return false;
    }

    public function forceDelete(User $user, Location $location): bool
    {
        return false;
    }
}
