<?php

namespace App\Policies;

use App\Models\LetterOfCredit;
use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class LetterOfCreditPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('letters_of_credit.view');
    }

    public function view(User $user, LetterOfCredit $model): bool
    {
        return $user->checkPermissionTo('letters_of_credit.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('letters_of_credit.create');
    }

    public function update(User $user, LetterOfCredit $model): bool
    {
        return $user->checkPermissionTo('letters_of_credit.update');
    }
}
