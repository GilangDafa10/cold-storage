<?php

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;
use App\Policies\Concerns\AuthorizesByRole;

class InvoicePolicy
{
    use AuthorizesByRole;

    public function delete(User $user, Invoice $invoice): bool
    {
        return ($user->role?->canDelete() ?? false) && ! $invoice->hasBillingSources();
    }

    public function restore(User $user, Invoice $invoice): bool
    {
        return false;
    }

    public function forceDelete(User $user, Invoice $invoice): bool
    {
        return false;
    }
}
