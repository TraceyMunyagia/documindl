<?php

namespace App\Notifications;

use App\Models\Business;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Every DocuMind notification carries a plain payload, built when it's created:
 * kind, business_id, business_name, title, body, url (a path), action (button text).
 * Queued sending then never has to reload models, and the bell needs no extra queries.
 */
abstract class DocuMindNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param array<string, mixed> $payload */
    public function __construct(public array $payload)
    {
        // Wait until the surrounding database transaction commits: no alerts about rolled-back work.
        $this->afterCommit();
    }

    /** "tasks" or "reminders": which email setting controls this notification. */
    abstract protected function category(): string;

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        if ($notifiable instanceof User && ! $notifiable->wantsEmail($this->category())) {
            return ['database'];
        }

        return ['database', 'mail'];
    }

    /** @return array<string, mixed> stored in the notifications table */
    public function toArray(object $notifiable): array
    {
        return $this->payload;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $business = $this->payload['business_name'];

        return (new MailMessage)
            ->subject("{$this->payload['title']} · {$business}")
            ->greeting("Hello {$notifiable->name},")
            ->line($this->payload['body'])
            // Through the notification, so it's marked read and opens in the right business.
            ->action($this->payload['action'], route('notifications.open', $this->id))
            ->line("You're getting this because you're part of {$business} on DocuMind. You can switch these emails off on your Notifications page.");
    }

    protected static function businessName(int $businessId): string
    {
        return (string) Business::query()->whereKey($businessId)->value('name');
    }

    protected static function sentence(?string $text): string
    {
        $text = trim((string) $text);

        return $text === '' ? '' : rtrim($text, '. ').'.';
    }
}
