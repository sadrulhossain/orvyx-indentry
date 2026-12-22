<?php

namespace App\Policies;

use App\Models\ShipmentBatch;
use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class ShipmentBatchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('shipment_batches.view');
    }

    public function view(User $user, ShipmentBatch $model): bool
    {
        return $user->checkPermissionTo('shipment_batches.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('shipment_batches.create');
    }

    public function update(User $user, ShipmentBatch $model): bool
    {
        return $user->checkPermissionTo('shipment_batches.update');
    }

    public function delete(User $user, ShipmentBatch $model): bool
    {
        return $user->checkPermissionTo('shipment_batches.delete');
    }
}
