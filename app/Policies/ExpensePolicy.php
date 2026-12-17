<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\RoleName;
use App\Models\Expense;
use App\Models\User;

class ExpensePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::ExpensesManage) || $user->hasPermission(Permission::AmountsView);
    }

    public function view(User $user, Expense $expense): bool
    {
        if (! $user->hasPermission(Permission::ExpensesManage)) {
            return false;
        }

        if ($expense->project !== null) {
            return $expense->project->isVisibleTo($user);
        }

        if ($user->hasRole(RoleName::Staff)) {
            return $expense->items()->whereHas('project', fn ($q) => $q->visibleTo($user))->exists();
        }

        return true;
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::ExpensesManage);
    }

    public function update(User $user, Expense $expense): bool
    {
        return $this->view($user, $expense) && ! $expense->isVoided();
    }

    public function void(User $user, Expense $expense): bool
    {
        return $this->view($user, $expense);
    }
}
