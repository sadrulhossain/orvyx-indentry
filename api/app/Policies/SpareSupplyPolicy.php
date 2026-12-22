<?php

namespace App\Policies;

use App\Models\SpareSupply;
use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class SpareSupplyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('spare_supplies.view');
    }

    public function view(User $user, SpareSupply $model): bool
    {
        return $user->checkPermissionTo('spare_supplies.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('spare_supplies.create');
    }

    public function update(User $user, SpareSupply $model): bool
    {
        return $user->checkPermissionTo('spare_supplies.update');
    }

    public function delete(User $user, SpareSupply $model): bool
    {
        return $user->checkPermissionTo('spare_supplies.delete');
    }
}
