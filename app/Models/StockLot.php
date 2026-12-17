<?php

namespace App\Models;

use App\Enums\ProjectStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'expense_item_id', 'source_lot_id', 'origin_project_id', 'project_id', 'name', 'sku', 'category', 'unit', 'notes',
    'unit_cost', 'qty_on_hand', 'qty_reserved', 'created_by',
])]
class StockLot extends Model
{
    protected function casts(): array
    {
        return [
            'unit_cost' => 'decimal:2',
            'qty_on_hand' => 'float',
            'qty_reserved' => 'float',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function originProject(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'origin_project_id');
    }

    /**
     * @return BelongsTo<ExpenseItem, $this>
     */
    public function expenseItem(): BelongsTo
    {
        return $this->belongsTo(ExpenseItem::class);
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * @return HasMany<StockAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(StockAllocation::class);
    }

    /**
     * Stok umum, atau stok proyek yang boleh dilihat pengguna.
     *
     * @param  Builder<StockLot>  $query
     * @return Builder<StockLot>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where(fn (Builder $lot) => $lot
            ->whereNull('project_id')
            ->orWhereHas('project', fn (Builder $project) => $project->visibleTo($user)));
    }

    /**
     * Lot berstok yang dapat dipilih pada laporan kerusakan, termasuk yang sedang dialokasikan.
     *
     * @param  Builder<StockLot>  $query
     * @return Builder<StockLot>
     */
    public function scopeReportableBy(Builder $query, User $user, ?Project $project = null): Builder
    {
        return $query->visibleTo($user)
            ->with('project:id,name')
            ->where('qty_on_hand', '>', 0)
            ->where(fn (Builder $lot) => $lot->whereNull('project_id')
                ->orWhereHas('project', fn (Builder $owner) => $owner
                    ->whereNotIn('status', [ProjectStatus::Selesai->value, ProjectStatus::Dibatalkan->value])
                    ->when($project, fn (Builder $one) => $one->whereKey($project->id))))
            ->orderBy('name')
            ->orderBy('id');
    }

    public function isVisibleTo(User $user): bool
    {
        return $this->project === null || $this->project->isVisibleTo($user);
    }

    public function available(): float
    {
        return round((float) $this->qty_on_hand - (float) $this->qty_reserved, 3);
    }

    public function isGeneralStock(): bool
    {
        return $this->project_id === null;
    }
}
