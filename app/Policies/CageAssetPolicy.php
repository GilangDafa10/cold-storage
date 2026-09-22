<?php

namespace App\Policies;

use App\Models\CageAsset;
use App\Models\User;
use App\Policies\Concerns\AuthorizesByRole;

/**
 * Master Data biasa (revisi P0 Item 1, 2026-09-22) — akses back office
 * standar (Admin+Supervisor), BUKAN Supervisor-only seperti Tarif/User.
 */
class CageAssetPolicy
{
    use AuthorizesByRole;

    public function restore(User $user, CageAsset $cageAsset): bool
    {
        return false;
    }

    public function forceDelete(User $user, CageAsset $cageAsset): bool
    {
        return false;
    }
}
