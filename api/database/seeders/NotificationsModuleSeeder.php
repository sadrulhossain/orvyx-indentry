<?php

namespace Database\Seeders;

use App\Models\NotificationTemplate;

/** The templates screen, and a row per declared template (never overwriting edited wording). */
class NotificationsModuleSeeder extends ModuleSeeder
{
    protected function menus(): array
    {
        return [
            ['title' => 'Access', 'sort' => 80, 'children' => [
                ['title' => 'Notification templates', 'permission' => 'notification_templates.view', 'path' => '/notification-templates', 'icon' => 'bell', 'sort' => 45],
            ]],
        ];
    }

    public function run(): void
    {
        parent::run();

        foreach (config('notification_templates') as $key => $default) {
            NotificationTemplate::query()->firstOrCreate(['key' => $key], $default);
        }
    }
}
