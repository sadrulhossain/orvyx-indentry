<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('orders.view');
    }

    public function view(User $user, Order $model): bool
    {
        return $user->checkPermissionTo('orders.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('orders.create');
    }

    public function update(User $user, Order $model): bool
    {
        return $user->checkPermissionTo('orders.update');
    }

    public function delete(User $user, Order $model): bool
    {
        return $user->checkPermissionTo('orders.delete');
    }

    /** Confirm or cancel an order. */
    public function confirm(User $user, Order $model): bool
    {
        return $user->checkPermissionTo('orders.confirm');
    }

    /** See and enter the internal cost. */
    public function viewCost(User $user): bool
    {
        return $user->checkPermissionTo('orders.view_cost');
    }
}
