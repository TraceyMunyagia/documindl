<?php

declare(strict_types=1);

namespace App\Actions\Tasks;

use App\Enums\TaskKind;
use App\Exceptions\TaskActionException;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Task;
use App\Models\User;
use App\Tasks\ApproverPicker;

final class ReassignTask
{
    public function __construct(private ApproverPicker $approvers) {}

    public function handle(Task $task, User $by, User $to): Task
    {
        if (! $to->belongsToBusiness($task->business_id)) {
            throw TaskActionException::notAMember();
        }

        $invoice = $task->taskable instanceof Invoice ? $task->taskable : null;

        // A task can only go to someone who could actually do it.
        $allowed = match ($task->kind) {
            TaskKind::Approve => $invoice !== null && $this->approvers->mayDecide($to, $invoice),
            TaskKind::Pay => $to->roleIn($task->business_id)?->canManage() ?? false,
            default => true,
        };

        if (! $allowed) {
            throw TaskActionException::cannotTake($to->name);
        }

        $from = $task->assigned_to;
        $task->forceFill(['assigned_to' => $to->getKey()])->save();

        AuditLog::record('task.reassigned', $task, ['from' => $from, 'to' => $to->getKey(), 'by' => $by->getKey()]);

        return $task;
    }
}
