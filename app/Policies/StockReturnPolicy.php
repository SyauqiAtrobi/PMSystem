<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\StockReturn;
use App\Models\User;

class StockReturnPolicy
{
    public function view(User $user, StockReturn $return): bool
    {
        return $user->hasPermission(Permission::ReturnsManage) && $return->project->isVisibleTo($user);
    }

    public function manage(User $user, StockReturn $return): bool
    {
        return $this->view($user, $return);
    }
}
