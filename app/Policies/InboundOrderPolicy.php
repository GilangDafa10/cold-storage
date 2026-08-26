<?php

namespace App\Policies;

use App\Models\InboundOrder;
use App\Models\User;
use App\Policies\Concerns\AuthorizesByRole;

class InboundOrderPolicy
{
    use AuthorizesByRole;

    public function restore(User $user, InboundOrder $inboundOrder): bool
    {
        return false;
    }

    public function forceDelete(User $user, InboundOrder $inboundOrder): bool
    {
        return false;
    }
}
