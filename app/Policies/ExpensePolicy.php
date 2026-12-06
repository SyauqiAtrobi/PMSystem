<?php

namespace App\Policies;

use App\Enums\Permission;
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
        return $user->hasPermission(Permission::ExpensesManage)
            && $expense->project->isVisibleTo($user);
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
