<?php

namespace App\Models;

use App\Enums\AllocationStatus;
use App\Enums\RefundStatus;
use App\Enums\ReturnCondition;
use App\Enums\ReturnResolution;
use App\Enums\ReturnStatus;
use App\Enums\ReturnType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable([
    'code', 'type', 'project_id', 'expense_item_id', 'stock_lot_id', 'order_item_id',
    'stock_allocation_id', 'is_undelivered', 'qty', 'unit_cost', 'credit_amount',
    'resolution', 'condition', 'reason', 'return_date', 'status', 'closed_at', 'created_by',
])]
class StockReturn extends Model
{
    protected $table = 'returns';

    protected function casts(): array
    {
        return [
            'type' => ReturnType::class,
            'resolution' => ReturnResolution::class,
            'condition' => ReturnCondition::class,
            'status' => ReturnStatus::class,
            'is_undelivered' => 'boolean',
            'qty' => 'float',
            'unit_cost' => 'decimal:2',
            'credit_amount' => 'decimal:2',
            'return_date' => 'date',
            'closed_at' => 'datetime',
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
     * @return BelongsTo<ExpenseItem, $this>
     */
    public function expenseItem(): BelongsTo
    {
        return $this->belongsTo(ExpenseItem::class);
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

    /**
     * @return HasMany<Refund, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class, 'return_id');
    }

    /**
     * @return MorphMany<Attachment, $this>
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    /**
     * Barang pengganti yang dikeluarkan untuk pelanggan.
     *
     * @return HasMany<StockAllocation, $this>
     */
    public function replacementAllocations(): HasMany
    {
        return $this->hasMany(StockAllocation::class, 'return_id');
    }

    /**
     * Barang pengganti yang diterima dari supplier.
     *
     * @return HasMany<GoodsReceipt, $this>
     */
    public function replacementReceipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class, 'return_id');
    }

    public function isOpen(): bool
    {
        return $this->status === ReturnStatus::Diproses;
    }

    public function refundedTotal(): float
    {
        return (float) $this->refunds()
            ->where('status', RefundStatus::Terealisasi->value)
            ->sum('amount');
    }

    /**
     * Barang pengganti: yang diterima dari supplier, atau yang dikeluarkan untuk pelanggan.
     */
    public function replacedQty(): float
    {
        if ($this->type === ReturnType::Customer) {
            return round((float) $this->replacementAllocations()
                ->where('status', AllocationStatus::Issued->value)
                ->sum('qty'), 3);
        }

        return round((float) $this->replacementReceipts()->whereNull('voided_at')->sum('qty'), 3);
    }

    /**
     * Batas total refund. Bagian retur supplier yang sudah diganti barang tidak dapat direfund lagi.
     */
    public function refundLimit(): float
    {
        return $this->type === ReturnType::Customer
            ? (float) $this->credit_amount
            : max(0.0, round($this->value() - $this->replacedQty() * (float) $this->unit_cost, 2));
    }

    /**
     * Nilai retur supplier yang belum dikembalikan atau diganti. Menjadi kerugian saat retur ditutup.
     */
    public function shortfall(): float
    {
        if ($this->type === ReturnType::Customer) {
            return 0.0;
        }

        return max(0.0, round($this->value() - $this->refundedTotal() - $this->replacedQty() * (float) $this->unit_cost, 2));
    }

    public function value(): float
    {
        return (float) $this->qty * (float) $this->unit_cost;
    }
}
