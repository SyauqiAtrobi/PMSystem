<?php

namespace App\Models;

use App\Enums\RefundDirection;
use App\Enums\RefundKind;
use App\Enums\RefundStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable([
    'code', 'project_id', 'return_id', 'order_id', 'kind', 'direction', 'amount',
    'status', 'realized_date', 'notes', 'created_by',
])]
class Refund extends Model
{
    protected function casts(): array
    {
        return [
            'kind' => RefundKind::class,
            'direction' => RefundDirection::class,
            'status' => RefundStatus::class,
            'amount' => 'decimal:2',
            'realized_date' => 'date',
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
     * @return BelongsTo<StockReturn, $this>
     */
    public function stockReturn(): BelongsTo
    {
        return $this->belongsTo(StockReturn::class, 'return_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return MorphMany<Attachment, $this>
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function isRealized(): bool
    {
        return $this->status === RefundStatus::Terealisasi;
    }
}
