<?php

namespace App\Policies;

use App\Models\MoneyReceipt;
use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class MoneyReceiptPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('money_receipts.view');
    }

    public function view(User $user, MoneyReceipt $model): bool
    {
        return $user->checkPermissionTo('money_receipts.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('money_receipts.create');
    }

    public function void(User $user, MoneyReceipt $model): bool
    {
        return $user->checkPermissionTo('money_receipts.void');
    }
}
