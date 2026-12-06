<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['project_id', 'order_id', 'complaint_date', 'description', 'status', 'resolution', 'created_by'])]
class Complaint extends Model
{
    public const STATUSES = ['baru', 'ditangani', 'selesai'];

    protected function casts(): array
    {
        return [
            'complaint_date' => 'date',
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
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'baru' => 'Baru',
            'ditangani' => 'Ditangani',
            'selesai' => 'Selesai',
            default => $this->status,
        };
    }

    public function statusBadge(): string
    {
        return match ($this->status) {
            'baru' => 'warning',
            'ditangani' => 'info',
            'selesai' => 'success',
            default => 'neutral',
        };
    }
}
