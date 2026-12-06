<?php

namespace App\Models;

use App\Enums\LossStatus;
use App\Enums\LossType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable([
    'code', 'type', 'project_id', 'stock_lot_id', 'return_id', 'refund_id', 'complaint_id',
    'item_name', 'qty', 'amount', 'incident_date', 'cause', 'description', 'status',
    'reported_by', 'verified_by', 'verified_at', 'voided_at', 'voided_by', 'void_reason',
])]
class LossRecord extends Model
{
    protected function casts(): array
    {
        return [
            'type' => LossType::class,
            'status' => LossStatus::class,
            'qty' => 'integer',
            'amount' => 'decimal:2',
            'incident_date' => 'date',
            'verified_at' => 'datetime',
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
     * @return BelongsTo<StockLot, $this>
     */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(StockLot::class, 'stock_lot_id');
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
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * @return MorphMany<Attachment, $this>
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    /**
     * Kerugian tanpa proyek berasal dari stok umum dan terlihat oleh semua pemilik izin kerusakan.
     *
     * @param  Builder<LossRecord>  $query
     * @return Builder<LossRecord>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where(fn (Builder $builder) => $builder->whereNull('project_id')
            ->orWhereHas('project', fn (Builder $project) => $project->visibleTo($user)));
    }

    /**
     * Dibuat sistem dari retur, refund, atau penyesuaian, sehingga hanya dikoreksi dari sumbernya.
     */
    public function isAutomatic(): bool
    {
        return $this->return_id !== null || $this->refund_id !== null || $this->type === LossType::Penyesuaian;
    }

    public function isVerified(): bool
    {
        return $this->status === LossStatus::Diverifikasi && $this->voided_at === null;
    }
}
