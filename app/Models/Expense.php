<?php

namespace App\Models;

use App\Enums\ExpenseCategory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'code', 'project_id', 'category', 'expense_date', 'amount',
    'shipping_cost', 'discount_amount', 'dp_percentage', 'dp_amount',
    'description', 'created_by', 'voided_at', 'voided_by', 'void_reason',
])]
class Expense extends Model
{
    protected function casts(): array
    {
        return [
            'category' => ExpenseCategory::class,
            'expense_date' => 'date',
            'amount' => 'decimal:2',
            'shipping_cost' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'dp_percentage' => 'decimal:2',
            'dp_amount' => 'decimal:2',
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
        return round((float) $this->items->sum(fn (ExpenseItem $item) => (float) $item->qty * (float) $item->unit_price), 2);
    }

    public function grandTotal(): float
    {
        return round((float) $this->amount, 2);
    }

    public function remainingBalance(): float
    {
        if ($this->dp_amount === null || (float) $this->dp_amount <= 0) {
            return 0.0;
        }

        return max(0.0, round((float) $this->amount - (float) $this->dp_amount, 2));
    }

    public function directCost(): float
    {
        return round((float) $this->amount - $this->itemsTotal(), 2);
    }

    public function isProjectLocked(): bool
    {
        if ($this->project !== null && $this->project->isLocked()) {
            return true;
        }

        return $this->items()->whereHas('project', fn ($q) => $q->whereIn('status', ['selesai', 'dibatalkan']))->exists();
    }

    public function hasActiveReceipt(): bool
    {
        return $this->items()->whereHas('receipts', fn ($query) => $query->whereNull('voided_at'))->exists();
    }
}
