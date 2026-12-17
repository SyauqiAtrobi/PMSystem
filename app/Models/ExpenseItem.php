<?php

namespace App\Models;

use App\Enums\MovementType;
use App\Enums\ReturnStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['expense_id', 'project_id', 'order_item_id', 'name', 'unit', 'qty', 'unit_price'])]
class ExpenseItem extends Model
{
    protected function casts(): array
    {
        return [
            'qty' => 'float',
            'unit_price' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Expense, $this>
     */
    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function resolvedProjectId(): ?int
    {
        return $this->project_id ?? $this->expense?->project_id;
    }

    public function resolvedProject(): ?Project
    {
        return $this->project ?? $this->expense?->project;
    }

    /**
     * @return BelongsTo<OrderItem, $this>
     */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    /**
     * @return HasMany<GoodsReceipt, $this>
     */
    public function receipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class);
    }

    /**
     * @return HasOne<StockLot, $this>
     */
    public function lot(): HasOne
    {
        return $this->hasOne(StockLot::class);
    }

    /**
     * Kedatangan pembelian saja; barang pengganti retur tidak mengurangi sisa kedatangan.
     */
    public function receivedQty(): float
    {
        return round((float) $this->receipts()->whereNull('voided_at')->whereNull('return_id')->sum('qty'), 3);
    }

    /**
     * Retur supplier untuk barang yang tidak jadi dikirim.
     *
     * @return HasMany<StockReturn, $this>
     */
    public function undeliveredReturns(): HasMany
    {
        return $this->hasMany(StockReturn::class, 'expense_item_id')
            ->where('is_undelivered', true)
            ->where('status', '!=', ReturnStatus::Dibatalkan->value);
    }

    public function undeliveredQty(): float
    {
        return round((float) $this->undeliveredReturns()->sum('qty'), 3);
    }

    /**
     * Barang yang masih ditunggu: qty beli lebih besar daripada diterima ditambah yang tidak jadi dikirim.
     *
     * @param  Builder<ExpenseItem>  $query
     * @return Builder<ExpenseItem>
     */
    public function scopeAwaitingDelivery(Builder $query): Builder
    {
        return $query
            ->whereHas('expense', fn (Builder $expense) => $expense->whereNull('voided_at'))
            ->whereRaw(
                'expense_items.qty > (select coalesce(sum(gr.qty), 0) from goods_receipts gr
                    where gr.expense_item_id = expense_items.id and gr.voided_at is null and gr.return_id is null)
                + (select coalesce(sum(r.qty), 0) from returns r
                    where r.expense_item_id = expense_items.id and r.is_undelivered = 1 and r.status != ?) + 0.0001',
                [ReturnStatus::Dibatalkan->value],
            );
    }

    public function remainingQty(): float
    {
        return max(0.0, round((float) $this->qty - $this->receivedQty() - $this->undeliveredQty(), 3));
    }

    /**
     * Harga tidak dapat diubah setelah lot dipakai, dipindah, diretur, atau rusak (BR-15).
     */
    public function isPriceLocked(): bool
    {
        return $this->lot !== null
            && $this->lot->movements()->where('type', '!=', MovementType::Receipt->value)->exists();
    }

    public function subtotal(): float
    {
        return (float) $this->qty * (float) $this->unit_price;
    }
}
