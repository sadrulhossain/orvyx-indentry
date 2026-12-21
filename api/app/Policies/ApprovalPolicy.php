<?php

namespace App\Policies;

use App\Models\Approval;
use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class ApprovalPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('approvals.view');
    }

    public function view(User $user, Approval $model): bool
    {
        return $user->checkPermissionTo('approvals.view');
    }

    /** Ask for approval of a document. */
    public function request(User $user): bool
    {
        return $user->checkPermissionTo('approvals.request');
    }

    /** Approve or reject; never your own request (the superadmin, who bypasses this policy, is the one exception). */
    public function decide(User $user, Approval $model): bool
    {
        return $user->checkPermissionTo('approvals.decide') && $model->requested_by !== $user->id;
    }

    /** Take back a request: the person who made it. */
    public function withdraw(User $user, Approval $model): bool
    {
        return $model->requested_by === $user->id && $user->checkPermissionTo('approvals.request');
    }
}
