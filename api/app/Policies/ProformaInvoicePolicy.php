<?php

namespace App\Policies;

use App\Models\ProformaInvoice;
use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class ProformaInvoicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('proforma_invoices.view');
    }

    public function view(User $user, ProformaInvoice $model): bool
    {
        return $user->checkPermissionTo('proforma_invoices.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('proforma_invoices.create');
    }

    public function update(User $user, ProformaInvoice $model): bool
    {
        return $user->checkPermissionTo('proforma_invoices.update');
    }
}
