<?php

namespace App\Services;

use App\Enums\AllocationStatus;
use App\Enums\LossStatus;
use App\Enums\LossType;
use App\Enums\MovementType;
use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Enums\RefundDirection;
use App\Enums\RefundKind;
use App\Enums\RefundStatus;
use App\Enums\ReturnCondition;
use App\Enums\ReturnResolution;
use App\Enums\ReturnStatus;
use App\Enums\ReturnType;
use App\Models\ExpenseItem;
use App\Models\LossRecord;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Project;
use App\Models\Refund;
use App\Models\StockAllocation;
use App\Models\StockLot;
use App\Models\StockMovement;
use App\Models\StockReturn;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReturnService
{
    public function __construct(
        private DocumentNumberService $numbers,
        private StockService $stock,
        private ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createSupplierReturn(array $data, User $user): StockReturn
    {
        $sourceItem = ExpenseItem::query()->with(['project', 'expense.project'])->findOrFail($data['expense_item_id']);
        $projectId = $sourceItem->resolvedProjectId();

        return Project::writable($projectId, function () use ($data, $user, $projectId) {
            $item = ExpenseItem::query()->with(['project', 'expense.project', 'lot', 'orderItem'])->lockForUpdate()->findOrFail($data['expense_item_id']);

            if ($item->expense->isVoided()) {
                throw ValidationException::withMessages(['expense' => 'Pengeluaran sudah dibatalkan.']);
            }

            $qty = round((float) $data['qty'], 3);
            $undelivered = (bool) ($data['is_undelivered'] ?? false);
            $resolution = ReturnResolution::from($data['resolution'] ?? 'refund');

            if ($qty <= 0) {
                throw ValidationException::withMessages(['qty' => 'Qty retur harus lebih dari 0.']);
            }

            if ($undelivered && $resolution === ReturnResolution::Penggantian) {
                throw ValidationException::withMessages([
                    'resolution' => 'Barang yang tidak jadi dikirim hanya dapat diselesaikan dengan refund.',
                ]);
            }

            if ($undelivered) {
                if ($qty > $item->remainingQty() + 0.0001) {
                    throw ValidationException::withMessages([
                        'qty' => "Qty melebihi sisa kedatangan ({$item->remainingQty()}).",
                    ]);
                }

                $lot = null;
                $unitCost = (float) $item->unit_price;
            } else {
                $lot = $item->lot;

                if ($lot === null) {
                    throw ValidationException::withMessages(['qty' => 'Barang belum diterima sehingga tidak dapat diretur.']);
                }

                if ($qty > $lot->available() + 0.0001) {
                    throw ValidationException::withMessages([
                        'qty' => "Qty melebihi stok tersedia ({$lot->available()}).",
                    ]);
                }

                $unitCost = (float) $lot->unit_cost;
            }

            $value = round($qty * $unitCost, 2);
            $credit = $resolution === ReturnResolution::Refund
                ? (float) ($data['credit_amount'] ?? $value)
                : 0.0;

            if ($resolution === ReturnResolution::Refund && ($credit <= 0 || $credit > $value + 0.001)) {
                throw ValidationException::withMessages([
                    'credit_amount' => $user->hasPermission(Permission::AmountsView)
                        ? "Nilai retur harus antara 0 dan {$value}."
                        : 'Nilai retur melebihi batas.',
                ]);
            }

            return DB::transaction(function () use ($data, $item, $projectId, $qty, $undelivered, $resolution, $lot, $unitCost, $credit, $user) {
                $return = StockReturn::query()->create([
                    'code' => $this->numbers->next('RTS'),
                    'type' => ReturnType::Supplier,
                    'project_id' => $projectId,
                    'expense_item_id' => $item->id,
                    'stock_lot_id' => $lot?->id,
                    'is_undelivered' => $undelivered,
                    'qty' => $qty,
                    'unit_cost' => $unitCost,
                    'credit_amount' => $credit,
                    'resolution' => $resolution,
                    'reason' => $data['reason'],
                    'return_date' => $data['return_date'] ?? now()->toDateString(),
                    'status' => ReturnStatus::Diproses,
                    'created_by' => $user->id,
                ]);

                if (! $undelivered) {
                    $this->stock->supplierReturn($return, $user);
                }

                if ($resolution === ReturnResolution::Refund && $credit > 0 && $projectId !== null) {
                    $this->createRefund([
                        'project_id' => $projectId,
                        'return_id' => $return->id,
                        'kind' => RefundKind::Retur->value,
                        'amount' => $credit,
                        'notes' => 'Refund retur supplier '.$return->code,
                    ], $user);
                }

                $this->logger->log('return.supplier_created', $return, ['qty' => $qty], $projectId);

                return $return->fresh(['refunds']);
            });
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createCustomerReturn(array $data, User $user): StockReturn
    {
        $orderItem = OrderItem::query()->findOrFail($data['order_item_id']);

        return Project::writable($orderItem->order->project_id, function () use ($data, $user, $orderItem) {
            $order = Order::query()->lockForUpdate()->findOrFail($orderItem->order_id);
            $item = OrderItem::query()->lockForUpdate()->findOrFail($data['order_item_id']);

            if ($order->completed_at === null || $order->isCancelled()) {
                throw ValidationException::withMessages([
                    'order' => 'Retur pelanggan hanya untuk pesanan yang sudah Selesai.',
                ]);
            }

            $qty = (int) $data['qty'];
            $returnable = $this->returnableQty($item);

            if ($qty <= 0 || $qty > $returnable) {
                throw ValidationException::withMessages([
                    'qty' => 'Qty retur melebihi sisa yang dapat diretur ('.$returnable.').',
                ]);
            }

            $condition = ReturnCondition::from($data['condition']);
            $resolution = ReturnResolution::from($data['resolution'] ?? 'refund');
            $maxCredit = round($qty * (float) $item->unit_price, 2);
            $credit = $resolution === ReturnResolution::Refund
                ? (float) ($data['credit_amount'] ?? $maxCredit)
                : 0.0;

            if ($resolution === ReturnResolution::Refund && ($credit < 0 || $credit > $maxCredit + 0.001)) {
                throw ValidationException::withMessages([
                    'credit_amount' => $user->hasPermission(Permission::AmountsView)
                        ? "Nilai pengurang pendapatan maksimal {$maxCredit}."
                        : 'Nilai pengurang pendapatan melebihi batas.',
                ]);
            }

            $allocation = $this->allocationForReturn($item, $qty);

            $lot = $allocation?->lot;

            return DB::transaction(function () use ($data, $item, $order, $qty, $condition, $resolution, $credit, $lot, $allocation, $user) {
                $return = StockReturn::query()->create([
                    'code' => $this->numbers->next('RTL'),
                    'type' => ReturnType::Customer,
                    'project_id' => $order->project_id,
                    'order_item_id' => $item->id,
                    'stock_lot_id' => $lot?->id,
                    'stock_allocation_id' => $allocation?->id,
                    'qty' => $qty,
                    'unit_cost' => $lot?->unit_cost ?? 0,
                    'credit_amount' => $credit,
                    'resolution' => $resolution,
                    'condition' => $condition,
                    'reason' => $data['reason'],
                    'return_date' => $data['return_date'] ?? now()->toDateString(),
                    'status' => ReturnStatus::Diproses,
                    'created_by' => $user->id,
                ]);

                $this->stock->customerReturn($return, $user);

                if ($resolution === ReturnResolution::Refund && $credit > 0) {
                    $this->createRefund([
                        'project_id' => $order->project_id,
                        'return_id' => $return->id,
                        'order_id' => $order->id,
                        'kind' => RefundKind::Retur->value,
                        'amount' => $credit,
                        'notes' => 'Refund retur pelanggan '.$return->code,
                    ], $user);
                }

                $order->status = OrderStatus::Retur;
                $order->save();

                $this->logger->log('return.customer_created', $return, ['qty' => $qty, 'condition' => $condition->value], $order->project_id);

                return $return->fresh(['refunds']);
            });
        }, 3);
    }

    /**
     * Satu retur memakai harga satu lot. Bila barang terjual dari beberapa lot, dicari lot yang masih cukup.
     */
    private function allocationForReturn(OrderItem $item, int $qty): ?StockAllocation
    {
        $allocations = $item->allocations()
            ->whereNull('return_id')
            ->where('status', AllocationStatus::Issued->value)
            ->latest('id')
            ->get();

        if ($allocations->isEmpty()) {
            return null;
        }

        $returned = StockReturn::query()
            ->whereIn('stock_allocation_id', $allocations->modelKeys())
            ->where('status', '!=', ReturnStatus::Dibatalkan->value)
            ->groupBy('stock_allocation_id')
            ->selectRaw('stock_allocation_id, SUM(qty) as total')
            ->pluck('total', 'stock_allocation_id');

        $remaining = fn (StockAllocation $allocation): int => $allocation->qty - (int) ($returned[$allocation->id] ?? 0);
        $match = $allocations->first(fn (StockAllocation $allocation) => $remaining($allocation) >= $qty);

        if ($match === null) {
            throw ValidationException::withMessages([
                'qty' => 'Barang berasal dari beberapa lot. Catat maksimal '.$allocations->max($remaining).' per retur.',
            ]);
        }

        return $match;
    }

    /**
     * Sisa tiap item pesanan yang masih dapat diretur pelanggan (BR-22).
     */
    public function returnableQty(OrderItem $item): int
    {
        return max(0, $item->qty - (int) StockReturn::query()
            ->where('order_item_id', $item->id)
            ->where('type', ReturnType::Customer->value)
            ->where('status', '!=', ReturnStatus::Dibatalkan->value)
            ->sum('qty'));
    }

    /**
     * Hal yang masih menghalangi penutupan retur.
     */
    /**
     * Mengubah tanggal dan alasan retur yang masih diproses. Data yang memengaruhi stok tidak ikut berubah.
     *
     * @param  array{return_date: string, reason: string}  $data
     */
    public function updateReturn(StockReturn $return, array $data, User $user): StockReturn
    {
        return Project::writable($return->project_id, function () use ($return, $data) {
            $return = StockReturn::query()->lockForUpdate()->findOrFail($return->id);

            if ($return->status !== ReturnStatus::Diproses) {
                throw ValidationException::withMessages(['return' => 'Hanya retur berstatus Diproses yang dapat diubah.']);
            }

            $before = ['return_date' => $return->return_date?->toDateString(), 'reason' => $return->reason];
            $return->return_date = $data['return_date'];
            $return->reason = $data['reason'];
            $return->save();

            $this->logger->log('return.updated', $return, ['before' => $before, 'after' => $data], $return->project_id);

            return $return;
        });
    }

    public function closingBarrier(StockReturn $return): ?string
    {
        if ($return->refunds()->where('status', RefundStatus::Diproses->value)->exists()) {
            return 'Masih ada refund berstatus Diproses. Realisasikan atau batalkan terlebih dahulu.';
        }

        if ($return->type === ReturnType::Customer
            && $return->resolution === ReturnResolution::Penggantian
            && $return->orderItem->tracks_stock
            && $return->replacedQty() < $return->qty) {
            return "Barang pengganti baru dikeluarkan {$return->replacedQty()} dari {$return->qty}.";
        }

        return null;
    }

    public function close(StockReturn $return, User $user): StockReturn
    {
        return Project::writable($return->project_id, function () use ($return, $user) {
            $return = StockReturn::query()->lockForUpdate()->findOrFail($return->id);

            if ($return->status !== ReturnStatus::Diproses) {
                throw ValidationException::withMessages(['return' => 'Retur sudah ditutup atau dibatalkan.']);
            }

            $barrier = $this->closingBarrier($return);

            if ($barrier !== null) {
                throw ValidationException::withMessages(['return' => $barrier]);
            }

            if ($return->type === ReturnType::Supplier) {
                $this->closeSupplierReturn($return, $user);
            } else {
                $this->closeCustomerReturn($return, $user);
            }

            $return->status = ReturnStatus::Selesai;
            $return->closed_at = now();
            $return->save();

            $this->logger->log('return.closed', $return, [], $return->project_id);

            return $return->fresh(['refunds']);
        });
    }

    private function closeSupplierReturn(StockReturn $return, User $user): void
    {
        $shortfall = $return->shortfall();

        if ($shortfall <= 0) {
            return;
        }

        $exists = LossRecord::query()
            ->where('type', LossType::SelisihRetur->value)
            ->where('return_id', $return->id)
            ->exists();

        if ($exists) {
            return;
        }

        LossRecord::query()->create([
            'code' => $this->numbers->next('KRG'),
            'type' => LossType::SelisihRetur,
            'project_id' => $return->project_id,
            'stock_lot_id' => $return->stock_lot_id,
            'return_id' => $return->id,
            'item_name' => $return->expenseItem?->name,
            'qty' => $return->qty,
            'amount' => $shortfall,
            'incident_date' => now()->toDateString(),
            'cause' => 'Kekurangan penyelesaian supplier',
            'description' => 'Selisih nilai retur supplier yang tidak dikembalikan atau diganti.',
            'status' => LossStatus::Diverifikasi,
            'reported_by' => $user->id,
            'verified_by' => $user->id,
            'verified_at' => now(),
        ]);
    }

    private function closeCustomerReturn(StockReturn $return, User $user): void
    {
        unset($user);

        $openReturns = StockReturn::query()
            ->where('order_item_id', $return->order_item_id)
            ->where('type', ReturnType::Customer->value)
            ->where('status', ReturnStatus::Diproses->value)
            ->whereKeyNot($return->id)
            ->exists();

        if ($openReturns) {
            return;
        }

        $order = $return->orderItem?->order;

        if ($order === null) {
            return;
        }

        $anyOpen = $order->returns()
            ->where('type', ReturnType::Customer->value)
            ->where('status', ReturnStatus::Diproses->value)
            ->whereKeyNot($return->id)
            ->exists();

        if (! $anyOpen && $order->status === OrderStatus::Retur) {
            $order->status = OrderStatus::Selesai;
            $order->save();
        }
    }

    public function cancel(StockReturn $return, string $reason, User $user): StockReturn
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Alasan wajib diisi.']);
        }

        return Project::writable($return->project_id, function () use ($return, $reason, $user) {
            $return = StockReturn::query()->lockForUpdate()->findOrFail($return->id);

            if ($return->status !== ReturnStatus::Diproses) {
                throw ValidationException::withMessages(['return' => 'Hanya retur berstatus Diproses yang dapat dibatalkan.']);
            }

            if ($return->refunds()->where('status', RefundStatus::Terealisasi->value)->exists() || $return->replacedQty() > 0) {
                throw ValidationException::withMessages([
                    'return' => 'Retur sudah memiliki refund terealisasi atau barang pengganti sehingga tidak dapat dibatalkan.',
                ]);
            }

            $this->reverseStockEffect($return, $user);

            foreach ($return->refunds()->where('status', RefundStatus::Diproses->value)->get() as $refund) {
                $refund->status = RefundStatus::Dibatalkan;
                $refund->save();
            }

            LossRecord::query()
                ->where('return_id', $return->id)
                ->whereNull('voided_at')
                ->update([
                    'voided_at' => now(),
                    'voided_by' => $user->id,
                    'void_reason' => 'Retur dibatalkan: '.$reason,
                ]);

            $return->status = ReturnStatus::Dibatalkan;
            $return->save();

            if ($return->type === ReturnType::Customer) {
                $this->closeCustomerReturn($return, $user);
            }

            $this->logger->log('return.cancelled', $return, ['reason' => $reason], $return->project_id);

            return $return->fresh(['refunds']);
        });
    }

    private function reverseStockEffect(StockReturn $return, User $user): void
    {
        $movements = StockMovement::query()
            ->where('reference_type', StockReturn::class)
            ->where('reference_id', $return->id)
            ->orderBy('qty')
            ->get();

        foreach ($movements as $movement) {
            $reversed = StockMovement::query()
                ->where('reversal_of_id', $movement->id)
                ->exists();

            if ($reversed) {
                continue;
            }

            $lot = StockLot::query()->lockForUpdate()->find($movement->stock_lot_id);

            if ($lot === null) {
                continue;
            }

            $delta = -$movement->qty;

            if ($lot->available() + $delta < 0) {
                throw ValidationException::withMessages([
                    'return' => 'Stok sudah berubah. Pembatalan retur tidak dapat dilakukan otomatis.',
                ]);
            }

            $lot->qty_on_hand += $delta;
            $lot->save();

            StockMovement::query()->create([
                'stock_lot_id' => $lot->id,
                'type' => MovementType::Reversal,
                'qty' => $delta,
                'unit_cost' => $movement->unit_cost,
                'project_id' => $movement->project_id,
                'order_item_id' => $movement->order_item_id,
                'reference_type' => StockReturn::class,
                'reference_id' => $return->id,
                'reversal_of_id' => $movement->id,
                'occurred_on' => now()->toDateString(),
                'notes' => 'Pembatalan retur',
                'created_by' => $user->id,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createRefund(array $data, User $user): Refund
    {
        $projectId = isset($data['return_id'])
            ? StockReturn::query()->findOrFail($data['return_id'])->project_id
            : (int) $data['project_id'];

        return Project::writable($projectId, function () use ($data, $user, $projectId) {
            $return = isset($data['return_id']) ? StockReturn::query()->lockForUpdate()->findOrFail($data['return_id']) : null;
            $amount = (float) $data['amount'];
            $kind = RefundKind::from($data['kind'] ?? 'retur');

            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'Nominal refund harus lebih dari 0.']);
            }

            if ($return !== null) {
                if (! $return->isOpen()) {
                    throw ValidationException::withMessages(['return_id' => 'Retur sudah ditutup atau dibatalkan.']);
                }

                $limit = $return->refundLimit();
                $used = (float) $return->refunds()->where('status', '!=', RefundStatus::Dibatalkan->value)->sum('amount');

                if ($used + $amount > $limit + 0.001) {
                    throw ValidationException::withMessages([
                        'amount' => $user->hasPermission(Permission::AmountsView)
                            ? 'Total refund melebihi nilai retur ('.number_format($limit, 0, ',', '.').').'
                            : 'Total refund melebihi nilai retur.',
                    ]);
                }
            }

            $direction = $return !== null && $return->type === ReturnType::Supplier
                ? RefundDirection::Masuk
                : RefundDirection::Keluar;

            $refund = Refund::query()->create([
                'code' => $this->numbers->next('RFD'),
                'project_id' => $projectId,
                'return_id' => $return?->id,
                'order_id' => $data['order_id'] ?? null,
                'kind' => $kind,
                'direction' => $direction,
                'amount' => $amount,
                'status' => RefundStatus::Diproses,
                'notes' => $data['notes'] ?? null,
                'created_by' => $user->id,
            ]);

            if ($kind === RefundKind::Kompensasi) {
                LossRecord::query()->create([
                    'code' => $this->numbers->next('KRG'),
                    'type' => LossType::Kompensasi,
                    'project_id' => $refund->project_id,
                    'refund_id' => $refund->id,
                    'item_name' => 'Kompensasi',
                    'amount' => $amount,
                    'incident_date' => now()->toDateString(),
                    'cause' => 'Kompensasi komplain',
                    'description' => $data['notes'] ?? 'Kompensasi pelanggan.',
                    'status' => LossStatus::Diverifikasi,
                    'reported_by' => $user->id,
                    'verified_by' => $user->id,
                    'verified_at' => now(),
                ]);
            }

            $this->logger->log('refund.created', $refund, ['amount' => $amount], $refund->project_id);

            return $refund;
        });
    }

    /**
     * Mengubah nominal dan catatan refund yang masih diproses; kerugian kompensasi ikut disesuaikan.
     *
     * @param  array{amount?: mixed, notes?: string|null}  $data
     */
    public function updateRefund(Refund $refund, array $data, User $user): Refund
    {
        return Project::writable($refund->project_id, function () use ($refund, $data, $user) {
            $refund = Refund::query()->lockForUpdate()->findOrFail($refund->id);

            if ($refund->status !== RefundStatus::Diproses) {
                throw ValidationException::withMessages(['refund' => 'Hanya refund Diproses yang dapat diubah.']);
            }

            $amount = array_key_exists('amount', $data) ? (float) $data['amount'] : (float) $refund->amount;

            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'Nominal refund harus lebih dari 0.']);
            }

            $return = $refund->return_id !== null ? StockReturn::query()->lockForUpdate()->find($refund->return_id) : null;

            if ($return !== null && abs($amount - (float) $refund->amount) > 0.001) {
                $others = (float) $return->refunds()
                    ->where('status', '!=', RefundStatus::Dibatalkan->value)
                    ->where('id', '!=', $refund->id)
                    ->sum('amount');
                $limit = $return->refundLimit();

                if ($others + $amount > $limit + 0.001) {
                    throw ValidationException::withMessages([
                        'amount' => $user->hasPermission(Permission::AmountsView)
                            ? 'Total refund melebihi nilai retur ('.number_format($limit, 0, ',', '.').').'
                            : 'Total refund melebihi nilai retur.',
                    ]);
                }
            }

            $before = ['amount' => (float) $refund->amount, 'notes' => $refund->notes];
            $refund->amount = $amount;
            $refund->notes = $data['notes'] ?? null;
            $refund->save();

            if ($refund->kind === RefundKind::Kompensasi) {
                LossRecord::query()
                    ->where('refund_id', $refund->id)
                    ->whereNull('voided_at')
                    ->update([
                        'amount' => $amount,
                        'description' => $refund->notes ?? 'Kompensasi pelanggan.',
                    ]);
            }

            $this->logger->log('refund.updated', $refund, ['before' => $before, 'after' => ['amount' => $amount, 'notes' => $refund->notes]], $refund->project_id);

            return $refund;
        });
    }

    public function realizeRefund(Refund $refund, string $date, User $user): Refund
    {
        return Project::writable($refund->project_id, function () use ($refund, $date) {
            $refund = Refund::query()->lockForUpdate()->findOrFail($refund->id);

            if ($refund->status !== RefundStatus::Diproses) {
                throw ValidationException::withMessages(['refund' => 'Refund sudah direalisasikan atau dibatalkan.']);
            }

            if ($date === '') {
                throw ValidationException::withMessages(['realized_date' => 'Tanggal realisasi wajib diisi.']);
            }

            $refund->status = RefundStatus::Terealisasi;
            $refund->realized_date = $date;
            $refund->save();

            $this->logger->log('refund.realized', $refund, ['amount' => (float) $refund->amount], $refund->project_id);

            return $refund;
        });
    }

    public function cancelRefund(Refund $refund, User $user): Refund
    {
        return Project::writable($refund->project_id, function () use ($refund, $user) {
            $refund = Refund::query()->lockForUpdate()->findOrFail($refund->id);

            if ($refund->status !== RefundStatus::Diproses) {
                throw ValidationException::withMessages(['refund' => 'Hanya refund Diproses yang dapat dibatalkan.']);
            }

            $refund->status = RefundStatus::Dibatalkan;
            $refund->save();

            LossRecord::query()
                ->where('refund_id', $refund->id)
                ->whereNull('voided_at')
                ->update([
                    'voided_at' => now(),
                    'voided_by' => $user->id,
                    'void_reason' => 'Refund dibatalkan',
                ]);

            $this->logger->log('refund.cancelled', $refund, [], $refund->project_id);

            return $refund;
        });
    }
}
