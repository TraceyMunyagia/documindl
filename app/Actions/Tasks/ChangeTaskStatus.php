<?php

declare(strict_types=1);

namespace App\Actions\Tasks;

use App\Enums\TaskStatus;
use App\Exceptions\TaskActionException;
use App\Models\AuditLog;
use App\Models\Task;
use App\Models\User;

final class ChangeTaskStatus
{
    public function handle(Task $task, User $user, TaskStatus $status): Task
    {
        if ($task->isAutomatic()) {
            throw TaskActionException::automatic();
        }

        $done = $status === TaskStatus::Done;

        $task->forceFill([
            'status' => $status,
            'completed_at' => $done ? now() : null,
            'completed_by' => $done ? $user->getKey() : null,
        ])->save();

        AuditLog::record('task.status_changed', $task, ['status' => $status->value]);

        return $task;
    }
}
