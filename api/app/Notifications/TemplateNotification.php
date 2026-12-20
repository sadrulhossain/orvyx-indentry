<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A rendered template, sent through the queue. Build it with App\Support\Notify. */
class TemplateNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  list<string>  $channels */
    public function __construct(
        public string $key,
        public string $subject,
        public string $body,
        public ?string $url,
        public array $channels,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return $this->channels;
    }

    /** Plain text only: placeholder values are user data and must not be read as markup. */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject($this->subject)->text('mail.notification', ['body' => $this->body]);
    }

    /** @return array<string, string|null> */
    public function toArray(object $notifiable): array
    {
        return ['key' => $this->key, 'subject' => $this->subject, 'body' => $this->body, 'url' => $this->url];
    }
}
