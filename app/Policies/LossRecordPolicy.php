<?php

namespace App\Policies;

use App\Enums\LossStatus;
use App\Enums\Permission;
use App\Models\LossRecord;
use App\Models\User;

class LossRecordPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::DamagesReport) || $user->hasPermission(Permission::LossesManage);
    }

    public function view(User $user, LossRecord $loss): bool
    {
        return $this->viewAny($user) && ($loss->project === null || $loss->project->isVisibleTo($user));
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::DamagesReport) || $user->hasPermission(Permission::LossesManage);
    }

    public function manage(User $user, LossRecord $loss): bool
    {
        return $user->hasPermission(Permission::LossesManage) && $this->view($user, $loss);
    }

    /**
     * Pelapor boleh melengkapi foto selama laporannya belum diproses.
     */
    public function attach(User $user, LossRecord $loss): bool
    {
        return $this->manage($user, $loss)
            || ($loss->reported_by === $user->id && $loss->status === LossStatus::Dilaporkan && $this->view($user, $loss));
    }

    public function update(User $user, LossRecord $loss): bool
    {
        return $this->manage($user, $loss) && $loss->voided_at === null;
    }
}
