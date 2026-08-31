<?php

namespace App\Policies;

use App\Models\Cage;
use App\Models\User;
use App\Policies\Concerns\AuthorizesByRole;

/**
 * Review #1 T-2 (2026-08-31): Cage read-only lewat CageResource (list +
 * detail), dibuat/diubah tetap cuma lewat Penimbangan/Scan Putaway/Pick/
 * Gate-Out — bukan lewat form CRUD Resource ini (create/update/delete di
 * bawah cuma ada supaya AuthorizesByRole tidak error method hilang, tapi
 * CageResource sendiri tidak mendaftarkan halaman create/edit).
 */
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
