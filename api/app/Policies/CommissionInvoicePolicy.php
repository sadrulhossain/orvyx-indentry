<?php

namespace App\Policies;

use App\Models\CommissionInvoice;
use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class CommissionInvoicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('commission_invoices.view');
    }

    public function view(User $user, CommissionInvoice $model): bool
    {
        return $user->checkPermissionTo('commission_invoices.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('commission_invoices.create');
    }

    public function update(User $user, CommissionInvoice $model): bool
    {
        return $user->checkPermissionTo('commission_invoices.update');
    }

    public function delete(User $user, CommissionInvoice $model): bool
    {
        return $user->checkPermissionTo('commission_invoices.delete');
    }

    /** Issue or cancel an invoice. */
    public function issue(User $user, CommissionInvoice $model): bool
    {
        return $user->checkPermissionTo('commission_invoices.issue');
    }
}
