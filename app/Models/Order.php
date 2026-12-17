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
    'project_id', 'code', 'invoice_code', 'invoice_sent_at',
    'physical_invoice_required', 'physical_invoice_sent',
    'company_name', 'pic_name', 'phone',
    'shipping_address', 'notes', 'is_self_pickup', 'courier_option', 'issue_bupot',
    'package_price', 'package_qty', 'shipping_cost', 'tax_percent', 'tax_amount', 'payment_terms',
    'status', 'completed_at', 'cancelled_at',
    'cancel_reason', 'created_by',
])]
class Order extends Model
{
    protected function casts(): array
    {
        return [
            'invoice_sent_at' => 'datetime',
            'physical_invoice_required' => 'boolean',
            'physical_invoice_sent' => 'boolean',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'is_self_pickup' => 'boolean',
            'issue_bupot' => 'boolean',
            'package_price' => 'decimal:2',
            'package_qty' => 'float',
            'shipping_cost' => 'decimal:2',
            'tax_percent' => 'decimal:2',
            'tax_amount' => 'decimal:2',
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

    /**
     * @return HasMany<OrderDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(OrderDelivery::class)->orderBy('shipped_date')->orderBy('id');
    }

    /**
     * Nilai barang saja: bila memakai harga 1 paket maka `package_price × package_qty`, selain itu jumlah subtotal item.
     */
    public function goodsTotal(): float
    {
        if ($this->package_price !== null && (float) $this->package_price > 0) {
            $qty = ($this->package_qty !== null && (float) $this->package_qty > 0) ? (float) $this->package_qty : 1.0;

            return round((float) $this->package_price * $qty, 2);
        }

        if ($this->relationLoaded('items')) {
            return round((float) $this->items->sum(fn (OrderItem $item) => $item->subtotal()), 2);
        }

        return round((float) $this->items()->sum(DB::raw('qty * unit_price')), 2);
    }

    public function subtotalAmount(): float
    {
        return round($this->goodsTotal() + (float) ($this->shipping_cost ?? 0), 2);
    }

    public function computedTaxAmount(): float
    {
        $percent = (float) ($this->tax_percent ?? 0);

        if ($percent > 0) {
            return round($this->subtotalAmount() * $percent / 100, 2);
        }

        return round((float) ($this->tax_amount ?? 0), 2);
    }

    public function total(): float
    {
        return round($this->subtotalAmount() + $this->computedTaxAmount(), 2);
    }

    public function totalQty(): float
    {
        if ($this->package_qty !== null && (float) $this->package_qty > 0 && $this->package_price !== null) {
            return round((float) $this->package_qty, 3);
        }

        if ($this->relationLoaded('items')) {
            return round((float) $this->items->sum('qty'), 3);
        }

        return round((float) $this->items()->sum('qty'), 3);
    }
}
