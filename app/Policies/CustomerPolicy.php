<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;
use App\Policies\Concerns\AuthorizesByRole;

class CustomerPolicy
{
    use AuthorizesByRole;

    public function create(User $user): bool
    {
        return $user->canCreateOperationalMaster();
    }

    public function restore(User $user, Customer $customer): bool
    {
        return false;
    }

    public function forceDelete(User $user, Customer $customer): bool
    {
        return false;
    }
}
