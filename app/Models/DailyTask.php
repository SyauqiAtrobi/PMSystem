<?php

namespace App\Models;

use App\Enums\Permission;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'title', 'description', 'assignee_id', 'project_id', 'task_date', 'deadline',
    'priority', 'status', 'progress', 'completed_at', 'created_by',
])]
class DailyTask extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'task_date' => 'date',
            'deadline' => 'datetime',
            'priority' => TaskPriority::class,
            'status' => TaskStatus::class,
            'progress' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return HasMany<TaskNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(TaskNote::class);
    }

    /**
     * @return HasMany<Attachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class, 'attachable_id')
            ->where('attachable_type', self::class);
    }

    /**
     * Pengelola melihat semua tugas pada proyek yang terlihat baginya; pengguna lain hanya tugasnya sendiri.
     *
     * @param  Builder<DailyTask>  $query
     * @return Builder<DailyTask>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where(fn (Builder $task) => $task
            ->where('assignee_id', $user->id)
            ->when($user->hasPermission(Permission::TasksManage), fn (Builder $managed) => $managed
                ->orWhereNull('project_id')
                ->orWhereHas('project', fn (Builder $project) => $project->visibleTo($user))));
    }

    public function isOverdue(): bool
    {
        return $this->deadline !== null
            && $this->status !== TaskStatus::Selesai
            && $this->deadline->isPast();
    }
}
