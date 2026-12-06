<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Refund;
use App\Models\User;

class RefundPolicy
{
    public function view(User $user, Refund $refund): bool
    {
        return $user->hasPermission(Permission::RefundsManage) && $refund->project->isVisibleTo($user);
    }

    public function manage(User $user, Refund $refund): bool
    {
        return $this->view($user, $refund);
    }
}
