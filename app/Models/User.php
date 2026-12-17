<?php

namespace App\Models;

use App\Enums\Permission;
use App\Enums\RoleName;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

#[Fillable(['name', 'username', 'email', 'password', 'role_id', 'phone', 'telegram_username', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * @return BelongsToMany<Project, $this>
     */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_members')->withTimestamps();
    }

    /**
     * @return HasMany<DailyTask, $this>
     */
    public function assignedTasks(): HasMany
    {
        return $this->hasMany(DailyTask::class, 'assignee_id');
    }

    public function hasRole(RoleName $role): bool
    {
        return $this->role?->name === $role->value;
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(RoleName::SuperAdmin);
    }

    public function hasPermission(Permission $permission): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        return $this->role?->hasPermission($permission) ?? false;
    }

    /**
     * @return array<int, string>
     */
    public function permissionNames(): array
    {
        return $this->role?->permissionNames() ?? [];
    }

    /**
     * Mengganti password dan mengakhiri sesi lain milik akun ini, karena password lama mungkin bocor.
     */
    public function changePassword(string $password, string $currentSessionId): void
    {
        $this->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();

        DB::table('sessions')->where('user_id', $this->id)->where('id', '!=', $currentSessionId)->delete();
    }

    public function roleLabel(): string
    {
        return $this->role?->label ?? '-';
    }
}
