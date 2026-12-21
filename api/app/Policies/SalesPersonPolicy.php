<?php

namespace App\Policies;

use App\Models\SalesPerson;
use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class SalesPersonPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('sales_persons.view');
    }

    public function view(User $user, SalesPerson $model): bool
    {
        return $user->checkPermissionTo('sales_persons.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('sales_persons.create');
    }

    public function update(User $user, SalesPerson $model): bool
    {
        return $user->checkPermissionTo('sales_persons.update');
    }

    public function delete(User $user, SalesPerson $model): bool
    {
        return $user->checkPermissionTo('sales_persons.delete');
    }
}
