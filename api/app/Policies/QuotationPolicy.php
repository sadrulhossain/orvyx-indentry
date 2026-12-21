<?php

namespace App\Policies;

use App\Models\Quotation;
use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class QuotationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('quotations.view');
    }

    public function view(User $user, Quotation $model): bool
    {
        return $user->checkPermissionTo('quotations.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('quotations.create');
    }

    public function update(User $user, Quotation $model): bool
    {
        return $user->checkPermissionTo('quotations.update');
    }

    public function delete(User $user, Quotation $model): bool
    {
        return $user->checkPermissionTo('quotations.delete');
    }

    /** Send a quotation to the buyer. */
    public function send(User $user, Quotation $model): bool
    {
        return $user->checkPermissionTo('quotations.send');
    }

    /** See and set the internal cost and margin. */
    public function viewCost(User $user): bool
    {
        return $user->checkPermissionTo('quotations.view_cost');
    }
}
