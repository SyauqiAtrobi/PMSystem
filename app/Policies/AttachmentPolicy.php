<?php

namespace App\Policies;

use App\Enums\AttachmentCategory;
use App\Enums\Permission;
use App\Models\Attachment;
use App\Models\DailyTask;
use App\Models\Expense;
use App\Models\FinancialTransaction;
use App\Models\LossRecord;
use App\Models\Order;
use App\Models\OrderDelivery;
use App\Models\Refund;
use App\Models\StockReturn;
use App\Models\User;

class AttachmentPolicy
{
    public function view(User $user, Attachment $attachment): bool
    {
        if ($attachment->category === AttachmentCategory::Nota && ! $user->hasPermission(Permission::AmountsView)) {
            return false;
        }

        return $this->parentVisible($user, $attachment);
    }

    public function delete(User $user, Attachment $attachment): bool
    {
        return $this->parentEditable($user, $attachment);
    }

    private function parentVisible(User $user, Attachment $attachment): bool
    {
        $parent = $attachment->attachable;

        return match (true) {
            $parent instanceof Order => $user->hasPermission(Permission::OrdersView) && $parent->project->isVisibleTo($user),
            $parent instanceof OrderDelivery => $user->hasPermission(Permission::OrdersView) && $parent->order->project->isVisibleTo($user),
            $parent instanceof Expense => $user->hasPermission(Permission::ExpensesManage) && ($parent->project === null || $parent->project->isVisibleTo($user)),
            $parent instanceof StockReturn, $parent instanceof Refund, $parent instanceof LossRecord, $parent instanceof FinancialTransaction => $user->can('view', $parent),
            $parent instanceof DailyTask => $user->can('view', $parent),
            default => false,
        };
    }

    private function parentEditable(User $user, Attachment $attachment): bool
    {
        $parent = $attachment->attachable;

        return match (true) {
            $parent instanceof Order => ($user->hasPermission(Permission::OrdersManage) || $user->hasPermission(Permission::OrdersProgress))
                && $parent->project->isVisibleTo($user),
            $parent instanceof OrderDelivery => ($user->hasPermission(Permission::OrdersManage) || $user->hasPermission(Permission::OrdersProgress))
                && $parent->order->project->isVisibleTo($user),
            $parent instanceof Expense => $user->hasPermission(Permission::ExpensesManage) && ($parent->project === null || $parent->project->isVisibleTo($user)),
            $parent instanceof StockReturn, $parent instanceof Refund => $user->can('manage', $parent),
            $parent instanceof LossRecord => $user->can('attach', $parent),
            $parent instanceof FinancialTransaction => $user->can('update', $parent),
            $parent instanceof DailyTask => $user->can('updateOwn', $parent),
            default => false,
        };
    }
}
