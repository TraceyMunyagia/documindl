<?php

namespace App\Notifications;

use App\Models\Business;
use App\Models\Task;
use Illuminate\Support\Str;

class TaskReminderNotification extends DocuMindNotification
{
    public static function for(Task $task, Business $business, int $days): self
    {
        return new self([
            'kind' => 'task.reminder',
            'business_id' => $business->getKey(),
            'business_name' => $business->name,
            'title' => $days === 0
                ? 'Task due today'
                : 'Task overdue by '.abs($days).' '.Str::plural('day', abs($days)),
            'body' => self::sentence($task->title),
            'url' => route('tasks.index', [], false),
            'action' => 'Open your tasks',
        ]);
    }

    protected function category(): string
    {
        return 'reminders';
    }
}
