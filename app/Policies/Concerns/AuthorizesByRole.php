<?php

namespace App\Policies\Concerns;

use App\Models\User;

/**
 * Logic role-access yang sama dipakai hampir semua policy (prd.md §4):
 * view/create/update terbuka untuk role "back office" (Admin+Supervisor
 * secara default), delete cuma Supervisor. Policy yang perlu beda (mis.
 * RateCardPolicy/UserPolicy — Admin dikecualikan) tinggal override
 * `allowedRoles()`.
 */
trait AuthorizesByRole
{
    /**
     * @return bool apakah $user boleh view/create/update resource ini.
     */
    protected function isAllowed(User $user): bool
    {
        return $user->role?->canAccessBackOffice() ?? false;
    }

    public function viewAny(User $user): bool
    {
        return $this->isAllowed($user);
    }

    public function view(User $user): bool
    {
        return $this->isAllowed($user);
    }

    public function create(User $user): bool
    {
        return $this->isAllowed($user);
    }

    public function update(User $user): bool
    {
        return $this->isAllowed($user);
    }

    /**
     * Hapus data cuma Supervisor (prd.md §4 poin "termasuk ... hapus
     * data" cuma disebut di baris Supervisor) — lihat App\UserRole
     * untuk catatan keputusan lengkap.
     */
    public function delete(User $user): bool
    {
        return $user->role?->canDelete() ?? false;
    }

    public function deleteAny(User $user): bool
    {
        return $user->role?->canDelete() ?? false;
    }
}
