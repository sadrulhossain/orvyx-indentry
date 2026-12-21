<?php

namespace App\Policies;

use App\Models\PriceList;
use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class PriceListPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('price_lists.view');
    }

    public function view(User $user, PriceList $model): bool
    {
        return $user->checkPermissionTo('price_lists.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('price_lists.create');
    }

    public function update(User $user, PriceList $model): bool
    {
        return $user->checkPermissionTo('price_lists.update');
    }

    public function delete(User $user, PriceList $model): bool
    {
        return $user->checkPermissionTo('price_lists.delete');
    }
}
