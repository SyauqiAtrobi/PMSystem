<?php

namespace App\Models;

use App\Enums\Permission;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['role_id', 'permission'])]
class RolePermission extends Model
{
    protected $table = 'role_permissions';

    public function permissionEnum(): ?Permission
    {
        return Permission::tryFrom($this->permission);
    }
}
