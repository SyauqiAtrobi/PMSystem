<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\RoleName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Facades\DB;

#[Fillable([
    'project_id', 'code', 'invoice_code', 'invoice_sent_at', 'company_name', 'pic_name', 'phone',
    'shipping_address', 'notes', 'is_self_pickup', 'status', 'completed_at', 'cancelled_at',
    'cancel_reason', 'created_by',
])]
class Order extends Model
{
    protected function casts(): array
    {
        return [
            'invoice_sent_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'is_self_pickup' => 'boolean',
            'status' => OrderStatus::class,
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
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * @return HasManyThrough<StockReturn, OrderItem, $this>
     */
    public function returns(): HasManyThrough
    {
        return $this->hasManyThrough(StockReturn::class, OrderItem::class, 'order_id', 'order_item_id');
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    public function isCompleted(): bool
    {
        return $this->completed_at !== null && ! $this->isCancelled();
    }

    /**
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasRole(RoleName::Staff)) {
            return $query->whereHas('project', fn (Builder $project) => $project->visibleTo($user));
        }

        return $query;
    }

    /**
     * Belum selesai dan tidak dibatalkan.
     *
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('cancelled_at')->whereNull('completed_at');
    }

    public function total(): float
    {
        return (float) $this->items()->sum(DB::raw('qty * unit_price'));
    }
}
