<?php

namespace App\Policies;

use App\Models\User;

/** Superadmin is handled by Gate::before. Series are seeded per document type; there is no create or delete. */
class NumberSeriesPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('number_series.view');
    }

    public function view(User $user): bool
    {
        return $user->checkPermissionTo('number_series.view');
    }

    public function update(User $user): bool
    {
        return $user->checkPermissionTo('number_series.update');
    }
}
