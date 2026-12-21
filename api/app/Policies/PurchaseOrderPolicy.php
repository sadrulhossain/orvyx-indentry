<?php

namespace App\Policies;

use App\Models\PurchaseOrder;
use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class PurchaseOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('purchase_orders.view');
    }

    public function view(User $user, PurchaseOrder $model): bool
    {
        return $user->checkPermissionTo('purchase_orders.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('purchase_orders.create');
    }

    public function update(User $user, PurchaseOrder $model): bool
    {
        return $user->checkPermissionTo('purchase_orders.update');
    }

    /** Issue a purchase order to the principal. */
    public function issue(User $user, PurchaseOrder $model): bool
    {
        return $user->checkPermissionTo('purchase_orders.issue');
    }
}
