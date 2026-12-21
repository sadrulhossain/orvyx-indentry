<?php

namespace App\Policies;

use App\Models\Principal;
use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class PrincipalPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('principals.view');
    }

    public function view(User $user, Principal $model): bool
    {
        return $user->checkPermissionTo('principals.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('principals.create');
    }

    public function update(User $user, Principal $model): bool
    {
        return $user->checkPermissionTo('principals.update');
    }

    public function delete(User $user, Principal $model): bool
    {
        return $user->checkPermissionTo('principals.delete');
    }
}
