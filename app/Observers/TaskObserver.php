<?php

namespace App\Observers;

use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskAssignedNotification;

class TaskObserver
{
    /** Covers workflow tasks (approve, pay, resubmit) and manual tasks for someone else. */
    public function created(Task $task): void
    {
        if ($task->assigned_to !== null && $task->assigned_to !== $task->created_by) {
            $this->notifyAssignee($task, $task->creator);
        }
    }

    public function updated(Task $task): void
    {
        if ($task->wasChanged('assigned_to') && $task->assigned_to !== null && $task->assigned_to !== auth()->id()) {
            $this->notifyAssignee($task, auth()->user());
        }
    }

    private function notifyAssignee(Task $task, ?User $by): void
    {
        $task->assignee?->notify(TaskAssignedNotification::for($task, $by));
    }
}
