<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\FinancialTransaction;
use App\Models\User;

class FinancialTransactionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::FinanceView);
    }

    public function view(User $user, FinancialTransaction $transaction): bool
    {
        return $user->hasPermission(Permission::FinanceView) && $this->projectVisible($user, $transaction);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::FinanceManage);
    }

    public function update(User $user, FinancialTransaction $transaction): bool
    {
        return $user->hasPermission(Permission::FinanceManage) && ! $transaction->isVoided()
            && $this->projectVisible($user, $transaction);
    }

    private function projectVisible(User $user, FinancialTransaction $transaction): bool
    {
        return $transaction->project === null || $transaction->project->isVisibleTo($user);
    }
}
