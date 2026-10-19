<?php

namespace App\Policies;

use App\Models\User;
use App\Policies\Concerns\AuthorizesByRole;
use App\UserRole;

/**
 * Users: Admin may read and delete operator accounts; only Supervisor manages accounts.
 */
class UserPolicy
{
    use AuthorizesByRole;

    protected function isAllowed(User $user): bool
    {
        return $user->role?->canManageUsersAndRates() ?? false;
    }

    public function viewAny(User $user): bool
    {
        return $user->role->canAccessBackOffice();
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, User $model): bool
    {
        if ($user->is($model)) {
            return false;
        }

        return $user->role === UserRole::SUPERVISOR
            || ($user->role === UserRole::ADMIN && in_array($model->role, [UserRole::FORKLIFT_DRIVER, UserRole::GATE_SECURITY], true));
    }

    public function deleteAny(User $user): bool
    {
        // Deletion is authorized per account, never as an unrestricted bulk operation.
        return false;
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
