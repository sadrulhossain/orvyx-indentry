<?php

namespace App\Policies;

use App\Models\MasterModel;
use App\Models\User;

/**
 * Policy of the master data lists in the master_data module (registered per model in AppServiceProvider,
 * by the module named in config/master_data.php). Laravel passes no class to class-level abilities, so each
 * module has its own subclass: MasterDataPolicy (master_data.*) and CurrencyDataPolicy (currencies.*).
 */
class MasterDataPolicy
{
    protected const MODULE = 'master_data';

    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo(static::MODULE.'.view');
    }

    public function view(User $user, MasterModel $model): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo(static::MODULE.'.create');
    }

    public function update(User $user, MasterModel $model): bool
    {
        return $user->checkPermissionTo(static::MODULE.'.update');
    }

    public function delete(User $user, MasterModel $model): bool
    {
        return $user->checkPermissionTo(static::MODULE.'.delete');
    }
}
