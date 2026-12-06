<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Project;
use App\Models\User;

class ProjectPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::ProjectsView);
    }

    public function view(User $user, Project $project): bool
    {
        return $user->hasPermission(Permission::ProjectsView) && $project->isVisibleTo($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::ProjectsManage);
    }

    public function update(User $user, Project $project): bool
    {
        return $user->hasPermission(Permission::ProjectsManage) && $project->isVisibleTo($user) && ! $project->isLocked();
    }

    public function delete(User $user, Project $project): bool
    {
        return $user->hasPermission(Permission::ProjectsManage) && $project->isVisibleTo($user) && ! $project->isLocked();
    }

    public function archive(User $user, Project $project): bool
    {
        return $user->hasPermission(Permission::ProjectsManage) && $project->isVisibleTo($user);
    }

    public function complete(User $user, Project $project): bool
    {
        return $user->hasPermission(Permission::ProjectsManage) && $project->isVisibleTo($user);
    }

    public function cancel(User $user, Project $project): bool
    {
        return $user->hasPermission(Permission::ProjectsManage) && $project->isVisibleTo($user);
    }

    public function reopen(User $user, Project $project): bool
    {
        return $user->hasPermission(Permission::ProjectsReopen) && $project->isVisibleTo($user);
    }
}
