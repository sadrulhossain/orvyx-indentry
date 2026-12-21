<?php

namespace App\Policies;

use App\Models\Inspection;
use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class InspectionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('inspections.view');
    }

    public function view(User $user, Inspection $model): bool
    {
        return $user->checkPermissionTo('inspections.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('inspections.create');
    }

    public function update(User $user, Inspection $model): bool
    {
        return $user->checkPermissionTo('inspections.update');
    }

    public function delete(User $user, Inspection $model): bool
    {
        return $user->checkPermissionTo('inspections.delete');
    }
}
