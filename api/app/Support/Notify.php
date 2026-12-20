<?php

namespace App\Support;

use App\Models\NotificationTemplate;
use App\Notifications\TemplateNotification;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

/** The one way to notify users: a template key declared in config/notification_templates.php. */
final class Notify
{
    /**
     * @param  iterable<int, object>  $users
     * @param  array<string, string|int>  $data  values for the {placeholders}
     * @param  ?string  $url  admin path to open from the in-app list, e.g. `/users`
     */
    public static function send(iterable $users, string $key, array $data = [], ?string $url = null): void
    {
        // Not config("...{$key}"): keys contain dots.
        $default = config('notification_templates')[$key] ?? throw new InvalidArgumentException("Unknown notification template [{$key}].");
        $template = NotificationTemplate::query()->where('key', $key)->first()?->only('subject', 'body', 'in_app', 'email') ?? $default;

        $channels = array_keys(array_filter(['database' => $template['in_app'], 'mail' => $template['email']]));

        if ($channels === []) {
            return;
        }

        $values = [];

        foreach ($data as $name => $value) {
            $values["{{$name}}"] = (string) $value;
        }

        Notification::send($users, new TemplateNotification($key, strtr($template['subject'], $values), strtr($template['body'], $values), $url, $channels));
    }
}
