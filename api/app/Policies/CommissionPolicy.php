<?php

namespace App\Policies;

use App\Models\Commission;
use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class CommissionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('commissions.view');
    }

    public function view(User $user, Commission $model): bool
    {
        return $user->checkPermissionTo('commissions.view');
    }

    /** Redo the open accruals of a shipment under today's rules. */
    public function accrue(User $user): bool
    {
        return $user->checkPermissionTo('commissions.accrue');
    }
}
