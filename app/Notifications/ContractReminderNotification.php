<?php

namespace App\Notifications;

use App\Models\Business;
use App\Models\Contract;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The same plain payload as the Week 12 notifications (kind, business_id, business_name, title, body, url, action),
 * so the bell, the notifications page and notifications.open handle it unchanged.
 */
class ContractReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param array<string, mixed> $payload */
    public function __construct(public array $payload)
    {
        $this->afterCommit();
    }

    /** @param 'notice'|'end' $type */
    public static function for(Contract $contract, Business $business, string $type, int $days, CarbonImmutable $date): self
    {
        $when = match (true) {
            $days === 0 => 'today',
            $days === 1 => 'tomorrow',
            default => "in {$days} days",
        };

        [$title, $body] = $type === 'notice'
            ? [
                $days === 0 ? "Last day to give notice: {$contract->title}" : "Give notice by {$date->format('j M Y')}: {$contract->title}",
                "{$contract->title} with {$contract->counterparty} renews automatically on {$contract->end_date->addDay()->format('j M Y')}. "
                    ."If you don't want it to renew, give notice {$when} ({$date->format('j M Y')}).",
            ]
            : [
                "{$contract->title} ends on {$date->format('j M Y')}",
                "{$contract->title} with {$contract->counterparty} ends {$when} and doesn't renew automatically. Renew it or plan a replacement.",
            ];

        return new self([
            'kind' => 'contract_reminder',
            'business_id' => $business->id,
            'business_name' => $business->name,
            'title' => $title,
            'body' => $body,
            'url' => route('contracts.show', $contract, false),
            'action' => 'Open contract',
        ]);
    }

    public function via(object $notifiable): array
    {
        // Use the same preference category as InvoiceReminderNotification.
        return $notifiable->wantsEmail('reminders') ? ['database', 'mail'] : ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return $this->payload;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("{$this->payload['title']} – {$this->payload['business_name']}")
            ->greeting("Hi {$notifiable->name},")
            ->line($this->payload['body'])
            ->action($this->payload['action'], route('notifications.open', $this->id));
    }
}
