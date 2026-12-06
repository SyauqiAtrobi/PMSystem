<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'project_id', 'expense_date', 'amount', 'description', 'created_by', 'voided_at', 'voided_by', 'void_reason'])]
class Expense extends Model
{
    protected function casts(): array
    {
        return [
            'expense_date' => 'date',
            'amount' => 'decimal:2',
            'voided_at' => 'datetime',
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
     * @return HasMany<ExpenseItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ExpenseItem::class);
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    public function itemsTotal(): float
    {
        return (float) $this->items->sum(fn (ExpenseItem $item) => $item->qty * (float) $item->unit_price);
    }

    public function directCost(): float
    {
        return (float) $this->amount - $this->itemsTotal();
    }

    public function hasActiveReceipt(): bool
    {
        return $this->items()->whereHas('receipts', fn ($query) => $query->whereNull('voided_at'))->exists();
    }
}
