<?php

declare(strict_types=1);

namespace App\Reminders;

use App\Enums\InvoiceKind;
use App\Enums\TaskKind;
use App\Enums\TaskStatus;
use App\Models\Business;
use App\Models\Invoice;
use App\Models\Scopes\BusinessScope;
use App\Models\SentReminder;
use App\Models\Task;
use App\Notifications\InvoiceReminderNotification;
use App\Notifications\TaskReminderNotification;
use App\Tasks\ApproverPicker;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

final class DueDateReminders
{
    public const int DUE_SOON_DAYS = 3;

    public function __construct(private ApproverPicker $approvers) {}

    /** @return array{invoices: int, tasks: int} notifications sent */
    public function run(Business $business): array
    {
        $today = CarbonImmutable::parse(now($business->timezone ?: config('documind.display_timezone'))->toDateString());

        return [
            'invoices' => $this->invoices($business, $today),
            'tasks' => $this->tasks($business, $today),
        ];
    }

    /**
     * One reminder per bucket: "due soon" (1–3 days), "due today", then one per overdue week.
     * Buckets instead of exact days mean a missed run is caught up next time, not skipped.
     */
    public static function reminderFor(int $daysUntilDue): string
    {
        return match (true) {
            $daysUntilDue > 0 => 'due_soon',
            $daysUntilDue === 0 => 'due_today',
            default => 'overdue_week_'.intdiv(-$daysUntilDue - 1, 7),
        };
    }

    private function invoices(Business $business, CarbonImmutable $today): int
    {
        $sent = 0;

        Invoice::withoutGlobalScope(BusinessScope::class)
            ->where('business_id', $business->getKey())
            ->where('kind', InvoiceKind::Invoice->value)
            ->outstanding()
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<=', $today->addDays(self::DUE_SOON_DAYS)->toDateString())
            ->with(['tasks' => fn ($query) => $query
                ->where('status', '!=', TaskStatus::Done->value)
                ->with('assignee')])
            ->orderBy('id')
            ->each(function (Invoice $invoice) use ($business, $today, &$sent): void {
                $days = $this->daysUntil($today, $invoice->due_date->toDateString());

                if (! $this->markSent($business, $invoice, self::reminderFor($days))) {
                    return; // already sent for this bucket
                }

                $recipients = $this->responsibleFor($invoice, $business);
                Notification::send($recipients, InvoiceReminderNotification::for($invoice, $business, $days));
                $sent += $recipients->count();
            });

        return $sent;
    }

    /** Manual tasks only: workflow tasks are covered by the invoice reminders above. */
    private function tasks(Business $business, CarbonImmutable $today): int
    {
        $sent = 0;

        Task::withoutGlobalScope(BusinessScope::class)
            ->where('business_id', $business->getKey())
            ->where('kind', TaskKind::General->value)
            ->open()
            ->whereNotNull('assigned_to')
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<=', $today->toDateString())
            ->with('assignee')
            ->orderBy('id')
            ->each(function (Task $task) use ($business, $today, &$sent): void {
                $days = $this->daysUntil($today, $task->due_date->toDateString());

                if ($task->assignee === null || ! $this->markSent($business, $task, self::reminderFor($days))) {
                    return;
                }

                $task->assignee->notify(TaskReminderNotification::for($task, $business, $days));
                $sent++;
            });

        return $sent;
    }

    /** Whoever holds the next step; if nobody does, the owners and managers. */
    private function responsibleFor(Invoice $invoice, Business $business): Collection
    {
        foreach ([TaskKind::Pay, TaskKind::Approve, TaskKind::Resubmit] as $kind) {
            $assignees = $invoice->tasks
                ->where('kind', $kind)
                ->pluck('assignee')
                ->filter()
                ->unique('id')
                ->values();

            if ($assignees->isNotEmpty()) {
                return $assignees;
            }
        }

        return $this->approvers->approvers($business);
    }

    /** Inserts the "sent" row; false if it already existed. Safe even if two runs overlap. */
    private function markSent(Business $business, Model $subject, string $reminder): bool
    {
        return SentReminder::query()->insertOrIgnore([
            'business_id' => $business->getKey(),
            'remindable_type' => $subject->getMorphClass(),
            'remindable_id' => $subject->getKey(),
            'reminder' => $reminder,
            'created_at' => now(),
        ]) === 1;
    }

    private function daysUntil(CarbonImmutable $today, string $date): int
    {
        return (int) round($today->diffInDays(CarbonImmutable::parse($date), false));
    }
}
