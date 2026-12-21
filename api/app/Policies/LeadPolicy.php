<?php

namespace App\Policies;

use App\Models\Lead;
use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class LeadPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('leads.view');
    }

    public function view(User $user, Lead $model): bool
    {
        return $user->checkPermissionTo('leads.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('leads.create');
    }

    public function update(User $user, Lead $model): bool
    {
        return $user->checkPermissionTo('leads.update');
    }

    public function delete(User $user, Lead $model): bool
    {
        return $user->checkPermissionTo('leads.delete');
    }

    /** Turn a lead's prospect into a buyer. */
    public function convert(User $user, Lead $model): bool
    {
        return $user->checkPermissionTo('leads.convert');
    }
}
