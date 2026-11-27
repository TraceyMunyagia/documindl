<?php

namespace App\Policies;

use App\Models\Task;
use App\Models\User;

class TaskPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->current_business_id !== null
            && $user->belongsToBusiness($user->current_business_id);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    /** Start, finish or reopen a manual task. Workflow tasks close themselves. */
    public function update(User $user, Task $task): bool
    {
        return $user->belongsToBusiness($task->business_id)
            && $task->isChangeableBy($user, $user->roleIn($task->business_id)?->canManage() ?? false);
    }

    public function assign(User $user, Task $task): bool
    {
        return $user->roleIn($task->business_id)?->canManage() ?? false;
    }

    /** May give new tasks to other people, not only to themselves. */
    public function assignOthers(User $user): bool
    {
        return $user->current_business_id !== null
            && ($user->roleIn($user->current_business_id)?->canManage() ?? false);
    }
}
