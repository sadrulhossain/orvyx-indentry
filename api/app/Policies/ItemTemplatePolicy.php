<?php

namespace App\Policies;

use App\Models\ItemTemplate;
use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class ItemTemplatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('item_templates.view');
    }

    public function view(User $user, ItemTemplate $model): bool
    {
        return $user->checkPermissionTo('item_templates.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('item_templates.create');
    }

    public function update(User $user, ItemTemplate $model): bool
    {
        return $user->checkPermissionTo('item_templates.update');
    }

    public function delete(User $user, ItemTemplate $model): bool
    {
        return $user->checkPermissionTo('item_templates.delete');
    }
}
