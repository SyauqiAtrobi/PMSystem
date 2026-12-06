<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::OrdersView);
    }

    public function view(User $user, Order $order): bool
    {
        return $user->hasPermission(Permission::OrdersView) && $order->project->isVisibleTo($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::OrdersManage);
    }

    public function update(User $user, Order $order): bool
    {
        return $user->hasPermission(Permission::OrdersManage)
            && $order->project->isVisibleTo($user)
            && ! $order->project->isLocked();
    }

    public function progress(User $user, Order $order): bool
    {
        return $user->hasPermission(Permission::OrdersProgress)
            && $order->project->isVisibleTo($user)
            && ! $order->project->isLocked();
    }

    public function complete(User $user, Order $order): bool
    {
        return $user->hasPermission(Permission::OrdersComplete)
            && $order->project->isVisibleTo($user)
            && ! $order->project->isLocked();
    }

    public function reopen(User $user, Order $order): bool
    {
        return $user->hasPermission(Permission::OrdersReopen)
            && $order->project->isVisibleTo($user)
            && ! $order->project->isLocked();
    }

    public function cancel(User $user, Order $order): bool
    {
        return $user->hasPermission(Permission::OrdersManage)
            && $order->project->isVisibleTo($user)
            && ! $order->project->isLocked();
    }

    public function attach(User $user, Order $order): bool
    {
        return ($user->hasPermission(Permission::OrdersManage) || $user->hasPermission(Permission::OrdersProgress))
            && $order->project->isVisibleTo($user);
    }
}
