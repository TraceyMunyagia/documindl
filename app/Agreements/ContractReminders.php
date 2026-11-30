<?php

declare(strict_types=1);

namespace App\Agreements;

use App\Enums\BusinessRole;
use App\Models\Contract;
use App\Models\User;
use App\Notifications\ContractReminderNotification;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Reminds people before notice deadlines (auto-renewing contracts) and end dates (the rest).
 * Each stage (30, 7, 1 days) is sent once, even if a day was missed. Keys include the date,
 * so changing the dates starts the reminders again.
 */
final class ContractReminders
{
    /** Smallest first: a contract 5 days out is in the "7" stage. */
    private const array STAGES = [1, 7, 30];

    public function send(CarbonImmutable $today): int
    {
        $sent = 0;

        Contract::withoutGlobalScopes()
            ->whereNull('cancelled_at')
            ->whereNotNull('end_date')
            ->whereBetween('end_date', [$today->toDateString(), $today->addDays(800)->toDateString()])
            ->with('business')
            ->lazyById(200)
            ->each(function (Contract $contract) use ($today, &$sent): void {
                $reminder = $this->reminderFor($contract, $today);

                if ($reminder === null || in_array($reminder['key'], $contract->reminders_sent ?? [], true)) {
                    return;
                }

                $recipients = $this->recipients($contract);

                if ($recipients->isNotEmpty()) {
                    Notification::send($recipients, ContractReminderNotification::for(
                        $contract, $contract->business, $reminder['type'], $reminder['days'], $reminder['date'],
                    ));
                }

                $contract->forceFill([
                    'reminders_sent' => array_slice([...($contract->reminders_sent ?? []), $reminder['key']], -20),
                ])->saveQuietly();

                $sent++;
            });

        return $sent;
    }

    /** @return array{type: 'notice'|'end', key: string, days: int, date: CarbonImmutable}|null */
    public function reminderFor(Contract $contract, CarbonImmutable $today): ?array
    {
        [$type, $date] = $contract->auto_renews
            ? ['notice', $contract->noticeDeadline()]
            : ['end', $contract->end_date];

        $days = Contract::daysUntil($date, $today);

        if ($days === null || $days < 0) {
            return null;
        }

        $stage = collect(self::STAGES)->first(fn (int $stage): bool => $days <= $stage);

        return $stage === null ? null : [
            'type' => $type,
            'key' => "{$type}:{$date->toDateString()}:{$stage}",
            'days' => $days,
            'date' => $date,
        ];
    }

    /** The responsible person if they're still a member; otherwise the business's owners and managers. */
    private function recipients(Contract $contract): Collection
    {
        $members = fn (?array $roles = null): Builder => User::query()->whereHas('businesses', fn (Builder $query) => $query
            ->where('businesses.id', $contract->business_id)
            ->when($roles, fn (Builder $query) => $query->whereIn('business_user.role', $roles)));

        if ($contract->owner_id !== null && ($owner = $members()->find($contract->owner_id)) !== null) {
            return collect([$owner]);
        }

        return $members([BusinessRole::Owner->value, BusinessRole::Manager->value])->get();
    }
}
