<?php

namespace App\Models;

use App\Enums\MovementType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable([
    'stock_lot_id', 'type', 'qty', 'unit_cost', 'project_id', 'order_item_id',
    'reference_type', 'reference_id', 'reversal_of_id', 'occurred_on', 'notes', 'created_by',
])]
class StockMovement extends Model
{
    protected function casts(): array
    {
        return [
            'type' => MovementType::class,
            'qty' => 'integer',
            'unit_cost' => 'decimal:2',
            'occurred_on' => 'date',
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
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Transaksi sumber: penerimaan, alokasi, retur, kerugian, atau lot asal/tujuan pemindahan.
     *
     * @return MorphTo<Model, $this>
     */
    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<StockMovement, $this>
     */
    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
