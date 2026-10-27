<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;
use App\Policies\Concerns\AuthorizesByRole;

class ProductPolicy
{
    use AuthorizesByRole;

    public function create(User $user): bool
    {
        return $user->canCreateOperationalMaster();
    }

    public function restore(User $user, Product $product): bool
    {
        return false;
    }

    public function forceDelete(User $user, Product $product): bool
    {
        return false;
    }
}
