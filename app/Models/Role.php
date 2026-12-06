<?php

namespace App\Models;

use App\Enums\Permission;
use App\Enums\RoleName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'label'])]
class Role extends Model
{
    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * @return HasMany<RolePermission, $this>
     */
    public function permissions(): HasMany
    {
        return $this->hasMany(RolePermission::class);
    }

    public function hasPermission(Permission $permission): bool
    {
        if ($this->name === RoleName::SuperAdmin->value) {
            return true;
        }

        return $this->permissions()->where('permission', $permission->value)->exists();
    }

    /**
     * @return array<int, string>
     */
    public function permissionNames(): array
    {
        if ($this->name === RoleName::SuperAdmin->value) {
            return array_map(fn (Permission $permission) => $permission->value, Permission::cases());
        }

        return $this->permissions()->pluck('permission')->all();
    }
}
