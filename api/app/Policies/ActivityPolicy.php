<?php

namespace App\Policies;

use App\Models\Activity;
use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class ActivityPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('activities.view');
    }

    public function view(User $user, Activity $model): bool
    {
        return $user->checkPermissionTo('activities.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('activities.create');
    }

    public function update(User $user, Activity $model): bool
    {
        return $user->checkPermissionTo('activities.update');
    }

    public function delete(User $user, Activity $model): bool
    {
        return $user->checkPermissionTo('activities.delete');
    }
}
