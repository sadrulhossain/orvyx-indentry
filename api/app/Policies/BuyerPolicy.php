<?php

namespace App\Policies;

use App\Models\Buyer;
use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class BuyerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('buyers.view');
    }

    public function view(User $user, Buyer $model): bool
    {
        return $user->checkPermissionTo('buyers.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('buyers.create');
    }

    public function update(User $user, Buyer $model): bool
    {
        return $user->checkPermissionTo('buyers.update');
    }

    public function delete(User $user, Buyer $model): bool
    {
        return $user->checkPermissionTo('buyers.delete');
    }

    /** Assign a buyer to a sales person, and transfer it to another. */
    public function assign(User $user, Buyer $model): bool
    {
        return $user->checkPermissionTo('buyers.assign');
    }
}
