<?php

namespace App\Policies;

use App\Models\ApprovalRule;
use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class ApprovalRulePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('approval_rules.view');
    }

    public function view(User $user, ApprovalRule $model): bool
    {
        return $user->checkPermissionTo('approval_rules.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('approval_rules.create');
    }

    public function update(User $user, ApprovalRule $model): bool
    {
        return $user->checkPermissionTo('approval_rules.update');
    }

    public function delete(User $user, ApprovalRule $model): bool
    {
        return $user->checkPermissionTo('approval_rules.delete');
    }
}
