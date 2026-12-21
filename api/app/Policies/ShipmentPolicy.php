<?php

namespace App\Policies;

use App\Models\Shipment;
use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class ShipmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('shipments.view');
    }

    public function view(User $user, Shipment $model): bool
    {
        return $user->checkPermissionTo('shipments.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('shipments.create');
    }

    public function update(User $user, Shipment $model): bool
    {
        return $user->checkPermissionTo('shipments.update');
    }

    public function delete(User $user, Shipment $model): bool
    {
        return $user->checkPermissionTo('shipments.delete');
    }

    /** Mark a shipment shipped, arrived or delivered. */
    public function ship(User $user, Shipment $model): bool
    {
        return $user->checkPermissionTo('shipments.ship');
    }
}
