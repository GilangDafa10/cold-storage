<?php

namespace App\Policies;

use App\Models\PalletType;
use App\Models\User;
use App\Policies\Concerns\AuthorizesByRole;

class PalletTypePolicy
{
    use AuthorizesByRole;

    public function restore(User $user, PalletType $palletType): bool
    {
        return false;
    }

    public function forceDelete(User $user, PalletType $palletType): bool
    {
        return false;
    }
}
