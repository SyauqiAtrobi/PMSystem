<?php

namespace App\Models;

use App\Enums\AllocationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'order_id', 'source', 'name', 'unit', 'qty', 'unit_price', 'tracks_stock', 'notes',
    'checked_at', 'checked_by',
])]
class OrderItem extends Model
{
    protected function casts(): array
    {
        return [
            'qty' => 'float',
            'unit_price' => 'decimal:2',
            'tracks_stock' => 'boolean',
            'checked_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function checkedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    /**
     * @return HasMany<StockAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(StockAllocation::class);
    }

    public function subtotal(): float
    {
        return (float) $this->qty * (float) $this->unit_price;
    }

    /**
     * Alokasi aktif untuk memenuhi pesanan. Barang pengganti retur tidak dihitung.
     */
    public function allocatedQty(): float
    {
        return round((float) $this->allocations()
            ->whereNull('return_id')
            ->whereIn('status', [AllocationStatus::Reserved->value, AllocationStatus::Issued->value])
            ->sum('qty'), 3);
    }

    public function isChecked(): bool
    {
        return $this->checked_at !== null;
    }
}
