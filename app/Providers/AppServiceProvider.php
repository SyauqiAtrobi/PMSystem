<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Models\Attachment;
use App\Models\DailyTask;
use App\Models\Expense;
use App\Models\FinancialTransaction;
use App\Models\LossRecord;
use App\Models\Order;
use App\Models\Project;
use App\Models\User;
use App\Policies\AttachmentPolicy;
use App\Policies\DailyTaskPolicy;
use App\Policies\ExpensePolicy;
use App\Policies\FinancialTransactionPolicy;
use App\Policies\LossRecordPolicy;
use App\Policies\OrderPolicy;
use App\Policies\ProjectPolicy;
use App\Policies\UserPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, function (User $user) use ($permission): bool {
                return $user->is_active && $user->hasPermission($permission);
            });
        }

        Gate::policy(Project::class, ProjectPolicy::class);
        Gate::policy(Order::class, OrderPolicy::class);
        Gate::policy(Expense::class, ExpensePolicy::class);
        Gate::policy(LossRecord::class, LossRecordPolicy::class);
        Gate::policy(FinancialTransaction::class, FinancialTransactionPolicy::class);
        Gate::policy(DailyTask::class, DailyTaskPolicy::class);
        Gate::policy(Attachment::class, AttachmentPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
    }
}
