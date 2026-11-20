<?php

namespace App\Policies;

use App\Models\InvoiceLine;
use App\Models\User;

class InvoiceLinePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role?->canAccessBackOffice() ?? false;
    }

    public function view(User $user, InvoiceLine $invoiceLine): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->role?->canAdjustInvoiceCharges() ?? false;
    }

    public function update(User $user, InvoiceLine $invoiceLine): bool
    {
        return $this->create($user) && $invoiceLine->invoice()->where('status', 'draft')->exists();
    }

    public function delete(User $user, InvoiceLine $invoiceLine): bool
    {
        return $this->update($user, $invoiceLine) && ! $invoiceLine->hasBillingSource();
    }

    public function deleteAny(User $user): bool
    {
        return $this->create($user);
    }

    public function restore(User $user, InvoiceLine $invoiceLine): bool
    {
        return false;
    }

    public function forceDelete(User $user, InvoiceLine $invoiceLine): bool
    {
        return false;
    }
}
