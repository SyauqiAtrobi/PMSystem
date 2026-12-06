<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\DailyTask;
use App\Models\User;

class DailyTaskPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::TasksUpdateOwn) || $user->hasPermission(Permission::TasksManage);
    }

    public function view(User $user, DailyTask $task): bool
    {
        if ($this->manages($user, $task)) {
            return true;
        }

        return $user->hasPermission(Permission::TasksUpdateOwn) && $task->assignee_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::TasksManage);
    }

    public function update(User $user, DailyTask $task): bool
    {
        return $this->manages($user, $task);
    }

    public function updateOwn(User $user, DailyTask $task): bool
    {
        if ($this->manages($user, $task)) {
            return true;
        }

        return $user->hasPermission(Permission::TasksUpdateOwn) && $task->assignee_id === $user->id;
    }

    private function manages(User $user, DailyTask $task): bool
    {
        return $user->hasPermission(Permission::TasksManage)
            && ($task->project === null || $task->project->isVisibleTo($user));
    }
}
