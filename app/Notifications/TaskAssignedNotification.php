<?php

namespace App\Notifications;

use App\Enums\TaskKind;
use App\Models\Invoice;
use App\Models\Task;
use App\Models\User;

class TaskAssignedNotification extends DocuMindNotification
{
    public static function for(Task $task, ?User $by): self
    {
        $invoice = $task->taskable instanceof Invoice ? $task->taskable : null;

        $title = match ($task->kind) {
            TaskKind::Approve => 'Invoice to approve',
            TaskKind::Pay => 'Invoice to pay',
            TaskKind::Resubmit => 'Invoice sent back to you',
            TaskKind::General => 'New task for you',
        };

        $body = implode(' ', array_filter([
            self::sentence($task->title.($by && $task->kind !== TaskKind::Resubmit ? " (from {$by->name})" : '')),
            $task->kind === TaskKind::Resubmit ? self::sentence($task->description) : null,
            $task->due_date ? 'Due '.$task->due_date->format('j M Y').'.' : null,
        ]));

        return new self([
            'kind' => 'task.assigned',
            'business_id' => $task->business_id,
            'business_name' => self::businessName($task->business_id),
            'title' => $title,
            'body' => $body,
            'url' => $invoice ? route('invoices.show', $invoice, false) : route('tasks.index', [], false),
            'action' => $invoice ? 'Open the invoice' : 'Open your tasks',
        ]);
    }

    protected function category(): string
    {
        return 'tasks';
    }
}
