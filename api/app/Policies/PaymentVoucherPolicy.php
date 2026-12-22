<?php

namespace App\Policies;

use App\Models\PaymentVoucher;
use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class PaymentVoucherPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('payment_vouchers.view');
    }

    public function view(User $user, PaymentVoucher $model): bool
    {
        return $user->checkPermissionTo('payment_vouchers.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('payment_vouchers.create');
    }

    public function void(User $user, PaymentVoucher $model): bool
    {
        return $user->checkPermissionTo('payment_vouchers.void');
    }
}
