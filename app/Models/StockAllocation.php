<?php

namespace App\Models;

use App\Enums\AllocationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['stock_lot_id', 'order_item_id', 'return_id', 'qty', 'status', 'created_by'])]
class StockAllocation extends Model
{
    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'status' => AllocationStatus::class,
        ];
    }

    /**
     * @return BelongsTo<StockLot, $this>
     */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(StockLot::class, 'stock_lot_id');
    }

    /**
     * @return BelongsTo<OrderItem, $this>
     */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function isActive(): bool
    {
        return in_array($this->status, [AllocationStatus::Reserved, AllocationStatus::Issued], true);
    }
}
