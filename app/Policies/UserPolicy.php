<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::UsersManage);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::UsersManage);
    }

    /**
     * Akun Super Admin hanya dikelola sesama Super Admin, agar `users.manage` tidak menjadi jalan ke akses penuh.
     */
    public function update(User $user, User $target): bool
    {
        return $user->hasPermission(Permission::UsersManage)
            && ($user->isSuperAdmin() || ! $target->isSuperAdmin());
    }

    public function managePermissions(User $user): bool
    {
        return $user->hasPermission(Permission::RolesManage);
    }
}
