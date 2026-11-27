<?php

declare(strict_types=1);

namespace App\Actions\Tasks;

use App\Enums\TaskKind;
use App\Enums\TaskStatus;
use App\Exceptions\TaskActionException;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Task;
use App\Models\User;

final class CreateTask
{
    public function handle(
        Business $business,
        User $creator,
        string $title,
        ?User $assignee = null,
        ?string $dueDate = null,
        ?string $description = null,
    ): Task {
        $assignee ??= $creator;

        if (! $assignee->belongsToBusiness($business)) {
            throw TaskActionException::notAMember();
        }

        $task = Task::create([
            'business_id' => $business->getKey(),
            'created_by' => $creator->getKey(),
            'assigned_to' => $assignee->getKey(),
            'kind' => TaskKind::General,
            'title' => trim($title),
            'description' => trim((string) $description) ?: null,
            'status' => TaskStatus::Open,
            'due_date' => $dueDate,
        ]);

        AuditLog::record('task.created', $task, ['assigned_to' => $assignee->getKey()]);

        return $task;
    }
}
