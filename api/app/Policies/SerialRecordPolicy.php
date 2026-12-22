<?php

namespace App\Policies;

use App\Models\SerialRecord;
use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class SerialRecordPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('serial_records.view');
    }

    public function view(User $user, SerialRecord $model): bool
    {
        return $user->checkPermissionTo('serial_records.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('serial_records.create');
    }

    public function update(User $user, SerialRecord $model): bool
    {
        return $user->checkPermissionTo('serial_records.update');
    }

    public function delete(User $user, SerialRecord $model): bool
    {
        return $user->checkPermissionTo('serial_records.delete');
    }
}
