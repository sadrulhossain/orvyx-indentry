<?php

namespace App\Policies;

use App\Models\Item;
use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class ItemPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('items.view');
    }

    public function view(User $user, Item $model): bool
    {
        return $user->checkPermissionTo('items.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('items.create');
    }

    public function update(User $user, Item $model): bool
    {
        return $user->checkPermissionTo('items.update');
    }

    public function delete(User $user, Item $model): bool
    {
        return $user->checkPermissionTo('items.delete');
    }
}
