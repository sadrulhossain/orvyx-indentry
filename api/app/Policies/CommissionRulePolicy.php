<?php

namespace App\Policies;

use App\Models\CommissionRule;
use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class CommissionRulePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('commission_rules.view');
    }

    public function view(User $user, CommissionRule $model): bool
    {
        return $user->checkPermissionTo('commission_rules.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('commission_rules.create');
    }

    public function update(User $user, CommissionRule $model): bool
    {
        return $user->checkPermissionTo('commission_rules.update');
    }

    public function delete(User $user, CommissionRule $model): bool
    {
        return $user->checkPermissionTo('commission_rules.delete');
    }
}
