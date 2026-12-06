<?php

namespace App\Models;

use App\Enums\Permission;
use App\Enums\ProjectStatus;
use App\Enums\RoleName;
use Closure;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

#[Fillable(['code', 'name', 'description', 'pic_id', 'start_date', 'target_date', 'status', 'notes', 'archived_at', 'created_by'])]
class Project extends Model
{
    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'target_date' => 'date',
            'status' => ProjectStatus::class,
            'completed_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function pic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_members')->withTimestamps();
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * @return HasMany<Expense, $this>
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /**
     * @return HasMany<StockReturn, $this>
     */
    public function returns(): HasMany
    {
        return $this->hasMany(StockReturn::class);
    }

    /**
     * @return HasMany<Complaint, $this>
     */
    public function complaints(): HasMany
    {
        return $this->hasMany(Complaint::class);
    }

    /**
     * @return HasMany<LossRecord, $this>
     */
    public function losses(): HasMany
    {
        return $this->hasMany(LossRecord::class);
    }

    public function isLocked(): bool
    {
        return $this->status === ProjectStatus::Selesai || $this->status === ProjectStatus::Dibatalkan;
    }

    /**
     * Transaksi untuk mengubah data proyek (BR-02). Baris proyek dikunci sebagai pernyataan pertama, sehingga
     * penyelesaian proyek dan perubahan lain menunggu giliran, dan pembacaan sesudahnya melihat data terbaru.
     * Data tanpa proyek (stok umum) tidak dikunci.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    public static function writable(?int $projectId, Closure $callback, int $attempts = 1): mixed
    {
        return DB::transaction(function () use ($projectId, $callback) {
            if ($projectId !== null && static::query()->lockForUpdate()->findOrFail($projectId)->isLocked()) {
                throw ValidationException::withMessages([
                    'project' => 'Proyek sudah selesai atau dibatalkan. Buka kembali proyek untuk mengubah data.',
                ]);
            }

            return $callback();
        }, $attempts);
    }

    public function hasCompletionBarrier(): bool
    {
        return $this->status === ProjectStatus::Selesai;
    }

    /**
     * Proyek yang terlihat oleh pengguna sesuai izin.
     *
     * @param  Builder<Project>  $query
     * @return Builder<Project>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->can(Permission::ProjectsView->value) && $user->hasRole(RoleName::Staff)) {
            return $query->where(function (Builder $builder) use ($user) {
                $builder->where('pic_id', $user->id)
                    ->orWhereHas('members', fn (Builder $members) => $members->where('users.id', $user->id));
            });
        }

        return $query;
    }

    public function isVisibleTo(User $user): bool
    {
        if (! $user->hasRole(RoleName::Staff)) {
            return $user->can(Permission::ProjectsView->value);
        }

        return $this->pic_id === $user->id
            || $this->members()->whereKey($user->id)->exists();
    }
}
