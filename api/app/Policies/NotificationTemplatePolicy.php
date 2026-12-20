<?php

namespace App\Policies;

use App\Models\NotificationTemplate;
use App\Models\User;

class NotificationTemplatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('notification_templates.view');
    }

    public function update(User $user, NotificationTemplate $template): bool
    {
        return $user->checkPermissionTo('notification_templates.update');
    }
}
