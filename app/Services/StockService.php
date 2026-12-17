<?php

namespace App\Services;

use App\Enums\AllocationStatus;
use App\Enums\LossStatus;
use App\Enums\LossType;
use App\Enums\MovementType;
use App\Enums\ReturnCondition;
use App\Enums\ReturnResolution;
use App\Enums\ReturnType;
use App\Models\Expense;
use App\Models\ExpenseItem;
use App\Models\GoodsReceipt;
use App\Models\LossRecord;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Project;
use App\Models\StockAllocation;
use App\Models\StockLot;
use App\Models\StockMovement;
use App\Models\StockReturn;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockService
{
    public function __construct(
        private DocumentNumberService $numbers,
        private ActivityLogger $logger,
    ) {}

    public function receive(ExpenseItem $item, float|int $qty, string $date, User $user, ?StockReturn $replacement = null, ?string $notes = null): GoodsReceipt
    {
        $qty = round((float) $qty, 3);
        $orderId = $item->orderItem?->order_id;
        $projectId = $item->resolvedProjectId();

        return Project::writable($projectId, function () use ($orderId, $projectId, $item, $qty, $date, $user, $replacement, $notes) {
            if ($qty <= 0) {
                throw ValidationException::withMessages(['qty' => 'Jumlah diterima harus lebih dari 0.']);
            }

            if ($orderId !== null) {
                Order::query()->lockForUpdate()->find($orderId);
            }

            Expense::query()->lockForUpdate()->findOrFail($item->expense_id);
            $item = ExpenseItem::query()->with('expense')->lockForUpdate()->findOrFail($item->id);

            if ($item->expense->isVoided()) {
                throw ValidationException::withMessages(['qty' => 'Pengeluaran sudah dibatalkan.']);
            }

            if ($replacement === null) {
                $remaining = $item->remainingQty();

                if ($qty > $remaining + 0.0001) {
                    throw ValidationException::withMessages([
                        'qty' => "Jumlah diterima melebihi sisa kedatangan ({$remaining}).",
                    ]);
                }
            } else {
                $replacement = StockReturn::query()->lockForUpdate()->findOrFail($replacement->id);
                $this->assertReplacementReceivable($item, $replacement, $qty);
            }

            $receipt = GoodsReceipt::query()->create([
                'expense_item_id' => $item->id,
                'return_id' => $replacement?->id,
                'qty' => $qty,
                'received_date' => $date,
                'notes' => $notes,
                'received_by' => $user->id,
            ]);

            $lot = $replacement?->lot ?? $item->lot;

            if ($lot === null) {
                $lot = StockLot::query()->create([
                    'expense_item_id' => $item->id,
                    'origin_project_id' => $projectId,
                    'project_id' => $projectId,
                    'name' => $item->name,
                    'unit' => $item->unit,
                    'unit_cost' => $item->unit_price,
                    'qty_on_hand' => 0,
                    'qty_reserved' => 0,
                    'created_by' => $user->id,
                ]);
            }

            $lot = StockLot::query()->lockForUpdate()->findOrFail($lot->id);

            $this->movement($lot, MovementType::Receipt, $qty, $date, $user, [
                'project_id' => $lot->project_id,
                'reference' => $receipt,
                'notes' => $replacement === null ? null : 'Barang pengganti retur '.$replacement->code,
            ], adjustOnHand: true);

            if ($replacement === null && $item->order_item_id !== null) {
                $orderItem = OrderItem::query()->lockForUpdate()->find($item->order_item_id);

                if ($orderItem !== null && ! $orderItem->order->isCancelled() && ! $orderItem->order->isCompleted()) {
                    $need = round((float) $orderItem->qty - $orderItem->allocatedQty(), 3);
                    $auto = min($lot->fresh()->available(), max(0.0, $need));

                    if ($auto > 0.0001) {
                        $this->allocate($orderItem, $lot->fresh(), $auto, $user);
                    }
                }
            }

            $this->logger->log('receipt.created', $receipt, ['qty' => $qty, 'lot_id' => $lot->id], $projectId);

            return $receipt;
        }, 3);
    }

    public function updateReceipt(GoodsReceipt $receipt, float|int $qty, string $date, ?string $notes, User $user): GoodsReceipt
    {
        $qty = round((float) $qty, 3);
        $item = $receipt->expenseItem;
        $projectId = $item->resolvedProjectId();

        return Project::writable($projectId, function () use ($receipt, $item, $projectId, $qty, $date, $notes, $user) {
            if ($qty <= 0) {
                throw ValidationException::withMessages(['qty' => 'Jumlah diterima harus lebih dari 0.']);
            }

            $receipt = GoodsReceipt::query()->lockForUpdate()->findOrFail($receipt->id);

            if ($receipt->isVoided()) {
                throw ValidationException::withMessages(['receipt' => 'Penerimaan sudah dibatalkan.']);
            }

            $item = ExpenseItem::query()->with('expense')->lockForUpdate()->findOrFail($item->id);
            $delta = round($qty - (float) $receipt->qty, 3);

            if ($delta > 0.0001) {
                $remaining = $item->remainingQty();

                if ($delta > $remaining + 0.0001) {
                    throw ValidationException::withMessages([
                        'qty' => 'Jumlah melebihi sisa kedatangan yang tersedia.',
                    ]);
                }
            }

            $lot = StockLot::query()->lockForUpdate()->find(
                StockMovement::query()
                    ->where('reference_type', GoodsReceipt::class)
                    ->where('reference_id', $receipt->id)
                    ->value('stock_lot_id')
            );

            if ($lot !== null && abs($delta) > 0.0001) {
                if ($delta < 0 && $lot->available() + $delta < -0.0001) {
                    throw ValidationException::withMessages([
                        'qty' => 'Sebagian barang sudah dialokasikan atau dipakai sehingga jumlah tidak dapat dikurangi.',
                    ]);
                }

                $this->movement($lot, MovementType::Receipt, $delta, $date, $user, [
                    'project_id' => $lot->project_id,
                    'reference' => $receipt,
                    'notes' => 'Perubahan penerimaan #'.$receipt->id,
                ], adjustOnHand: true);
            }

            $receipt->qty = $qty;
            $receipt->received_date = $date;
            $receipt->notes = $notes;
            $receipt->save();

            $this->logger->log('receipt.updated', $receipt, ['qty' => $qty], $projectId);

            return $receipt->fresh();
        }, 3);
    }

    private function assertReplacementReceivable(ExpenseItem $item, StockReturn $replacement, float|int $qty): void
    {
        if ($replacement->expense_item_id !== $item->id
            || $replacement->type !== ReturnType::Supplier
            || $replacement->resolution !== ReturnResolution::Penggantian
            || $replacement->is_undelivered
            || ! $replacement->isOpen()) {
            throw ValidationException::withMessages(['return_id' => 'Retur ini tidak menunggu barang pengganti.']);
        }

        $remaining = round((float) $replacement->qty - $replacement->replacedQty(), 3);

        if ($qty > $remaining + 0.0001) {
            throw ValidationException::withMessages([
                'qty' => "Jumlah pengganti melebihi sisa retur ({$remaining}).",
            ]);
        }
    }

    public function allocate(OrderItem $orderItem, StockLot $lot, float|int $qty, User $user): StockAllocation
    {
        $qty = round((float) $qty, 3);

        return Project::writable($orderItem->order->project_id, function () use ($orderItem, $lot, $qty, $user) {
            if ($qty <= 0) {
                throw ValidationException::withMessages(['qty' => 'Jumlah alokasi harus lebih dari 0.']);
            }

            $order = Order::query()->lockForUpdate()->findOrFail($orderItem->order_id);
            $orderItem = OrderItem::query()->lockForUpdate()->findOrFail($orderItem->id)->setRelation('order', $order);
            $lot = StockLot::query()->lockForUpdate()->findOrFail($lot->id);

            if ($orderItem->order->isCancelled() || $orderItem->order->isCompleted()) {
                throw ValidationException::withMessages(['qty' => 'Pesanan tidak dapat dialokasikan pada status ini.']);
            }

            if ($lot->project_id !== null && $lot->project_id !== $orderItem->order->project_id) {
                throw ValidationException::withMessages([
                    'qty' => 'Lot milik proyek lain. Pindahkan ke stok umum terlebih dahulu.',
                ]);
            }

            if ($lot->available() + 0.0001 < $qty) {
                throw ValidationException::withMessages([
                    'qty' => "Stok tersedia hanya {$lot->available()}.",
                ]);
            }

            $need = round((float) $orderItem->qty - $orderItem->allocatedQty(), 3);

            if ($qty > $need + 0.0001) {
                throw ValidationException::withMessages([
                    'qty' => "Kebutuhan item tersisa {$need}.",
                ]);
            }

            $lot->qty_reserved = round((float) $lot->qty_reserved + $qty, 3);
            $lot->save();

            $allocation = StockAllocation::query()->create([
                'stock_lot_id' => $lot->id,
                'order_item_id' => $orderItem->id,
                'qty' => $qty,
                'status' => AllocationStatus::Reserved,
                'created_by' => $user->id,
            ]);

            $this->logger->log('allocation.created', $allocation, ['qty' => $qty, 'lot_id' => $lot->id], $orderItem->order->project_id);

            return $allocation;
        }, 3);
    }

    /**
     * Melepas seluruh alokasi, atau sebagian bila `$qty` diisi. Bagian yang tersisa tetap dialokasikan.
     */
    public function release(StockAllocation $allocation, float|int|null $qty = null): void
    {
        Project::writable($allocation->orderItem->order->project_id, function () use ($allocation, $qty): void {
            $allocation = StockAllocation::query()->lockForUpdate()->findOrFail($allocation->id);

            if ($allocation->status === AllocationStatus::Issued) {
                throw ValidationException::withMessages([
                    'qty' => 'Alokasi sudah terpakai. Buka kembali pesanan terlebih dahulu.',
                ]);
            }

            if ($allocation->status !== AllocationStatus::Reserved) {
                return;
            }

            $lot = StockLot::query()->lockForUpdate()->findOrFail($allocation->stock_lot_id);
            $released = min($qty !== null ? round((float) $qty, 3) : (float) $allocation->qty, (float) $allocation->qty);
            $lot->qty_reserved = max(0.0, round((float) $lot->qty_reserved - $released, 3));
            $lot->save();

            if ($released + 0.0001 < (float) $allocation->qty) {
                $allocation->qty = round((float) $allocation->qty - $released, 3);
            } else {
                $allocation->status = AllocationStatus::Released;
            }

            $allocation->save();

            $this->logger->log('allocation.released', $allocation, ['qty' => $released, 'lot_id' => $lot->id], $allocation->orderItem->order->project_id);
        }, 3);
    }

    public function issue(StockAllocation $allocation, string $date, User $user): void
    {
        DB::transaction(function () use ($allocation, $date, $user): void {
            $allocation = StockAllocation::query()->lockForUpdate()->findOrFail($allocation->id);

            if ($allocation->status !== AllocationStatus::Reserved) {
                throw ValidationException::withMessages(['qty' => 'Alokasi tidak dalam status siap pakai.']);
            }

            $lot = StockLot::query()->lockForUpdate()->findOrFail($allocation->stock_lot_id);

            if ($lot->qty_on_hand < $allocation->qty) {
                throw ValidationException::withMessages(['qty' => 'Stok fisik tidak mencukupi untuk pemakaian.']);
            }

            $lot->qty_on_hand -= $allocation->qty;
            $lot->qty_reserved = max(0, $lot->qty_reserved - $allocation->qty);
            $lot->save();

            $this->movement($lot, MovementType::Issue, -$allocation->qty, $date, $user, [
                'project_id' => $allocation->orderItem->order->project_id,
                'order_item_id' => $allocation->order_item_id,
                'reference' => $allocation,
                'adjustOnHand' => false,
            ]);

            $allocation->status = AllocationStatus::Issued;
            $allocation->save();
        }, 3);
    }

    /**
     * Mengeluarkan barang pengganti retur pelanggan: stok turun dan HPP bertambah, pendapatan tetap (docs/01 tabel 8.4).
     */
    public function issueReplacement(StockReturn $return, StockLot $lot, float|int $qty, User $user): StockAllocation
    {
        $qty = round((float) $qty, 3);
        $orderId = $return->orderItem()->value('order_id');

        return Project::writable($return->project_id, function () use ($return, $lot, $qty, $user, $orderId) {
            Order::query()->lockForUpdate()->findOrFail($orderId);
            $return = StockReturn::query()->lockForUpdate()->findOrFail($return->id);
            $lot = StockLot::query()->lockForUpdate()->findOrFail($lot->id);

            if ($return->type !== ReturnType::Customer
                || $return->resolution !== ReturnResolution::Penggantian
                || ! $return->isOpen()) {
                throw ValidationException::withMessages(['return_id' => 'Retur ini tidak menunggu barang pengganti.']);
            }

            if ($lot->project_id !== null && $lot->project_id !== $return->project_id) {
                throw ValidationException::withMessages([
                    'qty' => 'Lot milik proyek lain. Pindahkan ke stok umum terlebih dahulu.',
                ]);
            }

            $remaining = $return->qty - $return->replacedQty();

            if ($qty <= 0 || $qty > $remaining) {
                throw ValidationException::withMessages([
                    'qty' => "Jumlah pengganti harus 1 sampai sisa retur ({$remaining}).",
                ]);
            }

            if ($qty > $lot->available()) {
                throw ValidationException::withMessages(['qty' => "Stok tersedia hanya {$lot->available()}."]);
            }

            $lot->qty_reserved += $qty;
            $lot->save();

            $allocation = StockAllocation::query()->create([
                'stock_lot_id' => $lot->id,
                'order_item_id' => $return->order_item_id,
                'return_id' => $return->id,
                'qty' => $qty,
                'status' => AllocationStatus::Reserved,
                'created_by' => $user->id,
            ]);

            $this->issue($allocation, now()->toDateString(), $user);
            $this->logger->log('return.replacement_issued', $return, ['qty' => $qty, 'lot_id' => $lot->id], $return->project_id);

            return $allocation->fresh();
        }, 3);
    }

    public function cancelReplacement(StockAllocation $allocation, User $user): void
    {
        $orderId = $allocation->orderItem()->value('order_id');

        Project::writable($allocation->orderItem->order->project_id, function () use ($allocation, $user, $orderId): void {
            Order::query()->lockForUpdate()->findOrFail($orderId);
            $return = StockReturn::query()->lockForUpdate()->findOrFail($allocation->return_id);

            if (! $return->isOpen()) {
                throw ValidationException::withMessages(['return_id' => 'Retur sudah ditutup atau dibatalkan.']);
            }

            $this->reverseIssue($allocation, $user);
            $this->release($allocation);
            $this->logger->log('return.replacement_cancelled', $return, ['allocation_id' => $allocation->id], $return->project_id);
        }, 3);
    }

    public function reverseIssue(StockAllocation $allocation, User $user): void
    {
        DB::transaction(function () use ($allocation, $user): void {
            $allocation = StockAllocation::query()->lockForUpdate()->findOrFail($allocation->id);

            if ($allocation->status !== AllocationStatus::Issued) {
                return;
            }

            $lot = StockLot::query()->lockForUpdate()->findOrFail($allocation->stock_lot_id);

            $issue = StockMovement::query()
                ->where('reference_type', StockAllocation::class)
                ->where('reference_id', $allocation->id)
                ->where('type', MovementType::Issue->value)
                ->latest('id')
                ->firstOrFail();

            $this->movement($lot, MovementType::Reversal, $allocation->qty, $issue->occurred_on->toDateString(), $user, [
                'project_id' => $allocation->orderItem->order->project_id,
                'order_item_id' => $allocation->order_item_id,
                'reference' => $allocation,
                'notes' => 'Pembalikan pemakaian',
                'reversal_of_id' => $issue->id,
                'adjustOnHand' => true,
            ]);

            $lot->qty_reserved += $allocation->qty;
            $lot->save();

            $allocation->status = AllocationStatus::Reserved;
            $allocation->save();
        }, 3);
    }

    /**
     * Memindahkan semua stok proyek yang tersedia ke stok umum (BR-01). Stok yang dialokasikan tidak ikut.
     *
     * @return int jumlah unit yang dipindahkan
     */
    public function transferAllToGeneral(Project $project, User $user): float
    {
        return Project::writable($project->id, function () use ($project, $user): float {
            $lots = StockLot::query()
                ->where('project_id', $project->id)
                ->whereColumn('qty_on_hand', '>', 'qty_reserved')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($lots->isEmpty()) {
                throw ValidationException::withMessages(['stock' => 'Tidak ada stok proyek yang tersedia untuk dipindahkan.']);
            }

            return round((float) $lots->sum(function (StockLot $lot) use ($user): float {
                $qty = $lot->available();
                $this->transferToGeneral($lot, $qty, $user, 'Pindahkan semua stok proyek');

                return $qty;
            }), 3);
        }, 3);
    }

    public function transferToGeneral(StockLot $lot, float|int $qty, User $user, ?string $reason = null): StockLot
    {
        $qty = round((float) $qty, 3);

        return Project::writable($lot->project_id, function () use ($lot, $qty, $user, $reason) {
            if ($qty <= 0) {
                throw ValidationException::withMessages(['qty' => 'Jumlah pindah harus lebih dari 0.']);
            }

            $lot = StockLot::query()->lockForUpdate()->findOrFail($lot->id);

            if ($lot->project_id === null) {
                throw ValidationException::withMessages(['qty' => 'Lot ini sudah berada di stok umum.']);
            }

            if ($qty > $lot->available() + 0.0001) {
                throw ValidationException::withMessages([
                    'qty' => "Jumlah melebihi stok tersedia ({$lot->available()}).",
                ]);
            }

            $target = StockLot::query()->create([
                'expense_item_id' => null,
                'source_lot_id' => $lot->id,
                'origin_project_id' => $lot->origin_project_id ?? $lot->project_id,
                'project_id' => null,
                'name' => $lot->name,
                'sku' => $lot->sku,
                'category' => $lot->category,
                'unit' => $lot->unit,
                'notes' => $lot->notes,
                'unit_cost' => $lot->unit_cost,
                'qty_on_hand' => 0,
                'qty_reserved' => 0,
                'created_by' => $user->id,
            ]);

            $this->movement($lot, MovementType::TransferOut, -$qty, now()->toDateString(), $user, [
                'project_id' => $lot->project_id,
                'reference' => $target,
                'notes' => $reason,
                'adjustOnHand' => true,
            ]);

            $this->movement($target, MovementType::TransferIn, $qty, now()->toDateString(), $user, [
                'reference' => $lot,
                'notes' => 'Pindahan dari '.$lot->name,
                'adjustOnHand' => true,
            ]);

            $this->logger->log('stock.transferred', $target, ['from_lot' => $lot->id, 'qty' => $qty], $lot->project_id);

            return $target->fresh();
        }, 3);
    }

    public function manualIn(
        ?int $projectId,
        string $name,
        string $unit,
        float|int $qty,
        float $unitCost,
        User $user,
        ?string $reason = null,
        ?string $sku = null,
        ?string $category = null,
    ): StockLot {
        $qty = round((float) $qty, 3);

        return Project::writable($projectId, function () use ($projectId, $name, $unit, $qty, $unitCost, $user, $reason, $sku, $category) {
            if ($qty <= 0) {
                throw ValidationException::withMessages(['qty' => 'Jumlah harus lebih dari 0.']);
            }

            $lot = StockLot::query()->create([
                'expense_item_id' => null,
                'origin_project_id' => null,
                'project_id' => $projectId,
                'name' => $name,
                'sku' => $sku !== null && trim($sku) !== '' ? trim($sku) : null,
                'category' => $category !== null && trim($category) !== '' ? trim($category) : null,
                'unit' => $unit === '' ? 'pcs' : $unit,
                'notes' => $reason !== null && trim($reason) !== '' ? trim($reason) : null,
                'unit_cost' => $unitCost,
                'qty_on_hand' => 0,
                'qty_reserved' => 0,
                'created_by' => $user->id,
            ]);

            $this->movement($lot, MovementType::ManualIn, $qty, now()->toDateString(), $user, [
                'project_id' => $projectId,
                'notes' => ($reason !== null && trim($reason) !== '') ? trim($reason) : 'Tambah stok manual',
                'adjustOnHand' => true,
            ]);

            $this->logger->log('stock.manual_in', $lot, ['qty' => $qty], $projectId);

            return $lot->fresh();
        }, 3);
    }

    public function adjust(StockLot $lot, float|int $delta, string $reason, User $user): ?LossRecord
    {
        $delta = round((float) $delta, 3);

        return Project::writable($lot->project_id, function () use ($lot, $delta, $reason, $user) {
            if (abs($delta) < 0.0001) {
                throw ValidationException::withMessages(['delta' => 'Jumlah penyesuaian tidak boleh 0.']);
            }

            if (trim($reason) === '') {
                throw ValidationException::withMessages(['reason' => 'Alasan penyesuaian wajib diisi.']);
            }

            $lot = StockLot::query()->lockForUpdate()->findOrFail($lot->id);

            if ($delta < 0 && ((float) $lot->qty_on_hand + $delta) + 0.0001 < (float) $lot->qty_reserved) {
                throw ValidationException::withMessages([
                    'delta' => 'Penyesuaian akan membuat stok fisik di bawah jumlah dialokasikan.',
                ]);
            }

            $loss = $delta > 0 ? null : LossRecord::query()->create([
                'code' => $this->numbers->next('KRG'),
                'type' => LossType::Penyesuaian,
                'project_id' => $lot->project_id,
                'stock_lot_id' => $lot->id,
                'item_name' => $lot->name,
                'qty' => abs($delta),
                'amount' => round(abs($delta) * (float) $lot->unit_cost, 2),
                'incident_date' => now()->toDateString(),
                'cause' => 'Penyesuaian stok',
                'description' => $reason,
                'status' => LossStatus::Diverifikasi,
                'reported_by' => $user->id,
                'verified_by' => $user->id,
                'verified_at' => now(),
            ]);

            $this->movement($lot, MovementType::Adjustment, $delta, now()->toDateString(), $user, [
                'project_id' => $lot->project_id,
                'reference' => $loss,
                'notes' => $reason,
                'adjustOnHand' => true,
            ]);

            if ($loss !== null) {
                $this->logger->log('loss.created', $loss, ['amount' => (float) $loss->amount], $lot->project_id);
            }

            return $loss;
        }, 3);
    }

    public function supplierReturn(StockReturn $return, User $user): void
    {
        DB::transaction(function () use ($return, $user): void {
            $lot = StockLot::query()->lockForUpdate()->find($return->stock_lot_id);

            if ($lot === null) {
                return;
            }

            if ($return->qty > $lot->available()) {
                throw ValidationException::withMessages([
                    'qty' => 'Barang sedang dialokasikan. Lepas alokasi terlebih dahulu.',
                ]);
            }

            $this->movement($lot, MovementType::SupplierReturn, -$return->qty, $return->return_date->toDateString(), $user, [
                'project_id' => $return->project_id,
                'reference' => $return,
                'adjustOnHand' => true,
            ]);
        }, 3);
    }

    public function customerReturn(StockReturn $return, User $user): void
    {
        DB::transaction(function () use ($return, $user): void {
            $lot = $return->lot;

            if ($lot === null && $return->stock_allocation_id !== null) {
                $lot = StockAllocation::query()->find($return->stock_allocation_id)?->lot;
            }

            if ($lot === null) {
                return;
            }

            $lot = StockLot::query()->lockForUpdate()->findOrFail($lot->id);
            $date = $return->return_date->toDateString();

            if ($return->condition === ReturnCondition::TidakKembali) {
                return;
            }

            $this->movement($lot, MovementType::CustomerReturn, $return->qty, $date, $user, [
                'project_id' => $return->project_id,
                'reference' => $return,
                'adjustOnHand' => true,
            ]);

            if ($return->condition === ReturnCondition::Rusak) {
                $this->movement($lot, MovementType::Damage, -$return->qty, $date, $user, [
                    'project_id' => $return->project_id,
                    'reference' => $return,
                    'adjustOnHand' => true,
                ]);

                LossRecord::query()->create([
                    'code' => $this->numbers->next('KRG'),
                    'type' => LossType::Kerusakan,
                    'project_id' => $return->project_id,
                    'stock_lot_id' => $lot->id,
                    'return_id' => $return->id,
                    'item_name' => $lot->name,
                    'qty' => $return->qty,
                    'amount' => round($return->qty * (float) $lot->unit_cost, 2),
                    'incident_date' => $date,
                    'cause' => 'Retur pelanggan rusak',
                    'description' => 'Barang retur pelanggan dalam kondisi rusak.',
                    'status' => LossStatus::Diverifikasi,
                    'reported_by' => $user->id,
                    'verified_by' => $user->id,
                    'verified_at' => now(),
                ]);
            }
        }, 3);
    }

    public function confirmDamage(LossRecord $loss, User $user): void
    {
        DB::transaction(function () use ($loss, $user): void {
            $lot = StockLot::query()->lockForUpdate()->find($loss->stock_lot_id);

            if ($lot === null) {
                return;
            }

            $qty = (int) $loss->qty;

            if ($qty > $lot->available()) {
                throw ValidationException::withMessages([
                    'qty' => 'Barang sedang dialokasikan. Lepas alokasi terlebih dahulu.',
                ]);
            }

            $this->movement($lot, MovementType::Damage, -$qty, $loss->incident_date->toDateString(), $user, [
                'project_id' => $loss->project_id,
                'reference' => $loss,
                'adjustOnHand' => true,
            ]);

            $loss->amount = round($qty * (float) $lot->unit_cost, 2);
        }, 3);
    }

    public function reverseDamage(LossRecord $loss, User $user): void
    {
        DB::transaction(function () use ($loss, $user): void {
            $movement = StockMovement::query()
                ->where('reference_type', LossRecord::class)
                ->where('reference_id', $loss->id)
                ->where('type', MovementType::Damage->value)
                ->first();

            if ($movement === null) {
                return;
            }

            $lot = StockLot::query()->lockForUpdate()->findOrFail($movement->stock_lot_id);

            $this->movement($lot, MovementType::Reversal, abs($movement->qty), now()->toDateString(), $user, [
                'project_id' => $movement->project_id,
                'notes' => 'Pembalikan kerusakan',
                'reversal_of_id' => $movement->id,
                'adjustOnHand' => true,
            ]);
        }, 3);
    }

    public function reverseReceipt(GoodsReceipt $receipt, User $user, string $reason): void
    {
        Project::writable($receipt->expenseItem->resolvedProjectId(), function () use ($receipt, $user, $reason): void {
            $receipt = GoodsReceipt::query()->lockForUpdate()->findOrFail($receipt->id);

            if ($receipt->isVoided()) {
                throw ValidationException::withMessages(['receipt' => 'Penerimaan sudah dibatalkan.']);
            }

            $lot = StockLot::query()->lockForUpdate()->find(
                StockMovement::query()
                    ->where('reference_type', GoodsReceipt::class)
                    ->where('reference_id', $receipt->id)
                    ->value('stock_lot_id')
            );

            if ($lot === null) {
                return;
            }

            if ($lot->available() + 0.0001 < (float) $receipt->qty) {
                throw ValidationException::withMessages([
                    'qty' => 'Sebagian barang sudah terpakai atau dialokasikan. Batalkan alokasi/pemakaian terlebih dahulu.',
                ]);
            }

            $original = StockMovement::query()
                ->where('reference_type', GoodsReceipt::class)
                ->where('reference_id', $receipt->id)
                ->where('type', MovementType::Receipt->value)
                ->first();

            $this->movement($lot, MovementType::Reversal, -$receipt->qty, now()->toDateString(), $user, [
                'project_id' => $lot->project_id,
                'notes' => 'Pembatalan penerimaan: '.$reason,
                'reversal_of_id' => $original?->id,
                'adjustOnHand' => true,
            ]);

            $receipt->voided_at = now();
            $receipt->voided_by = $user->id;
            $receipt->void_reason = $reason;
            $receipt->save();
        }, 3);
    }

    /**
     * Catat mutasi dan (opsional) sesuaikan qty fisik lot.
     *
     * @param  array<string, mixed>  $options
     */
    private function movement(StockLot $lot, MovementType $type, float|int $qty, string $date, User $user, array $options = [], bool $adjustOnHand = false): StockMovement
    {
        $qty = round((float) $qty, 3);
        $reference = $options['reference'] ?? null;
        $adjustOnHand = $options['adjustOnHand'] ?? $adjustOnHand;

        if (array_key_exists('adjustOnHand', $options)) {
            unset($options['adjustOnHand']);
        }

        unset($options['reference']);

        if ($adjustOnHand) {
            $newOnHand = round((float) $lot->qty_on_hand + $qty, 3);

            if ($newOnHand < -0.0001) {
                throw ValidationException::withMessages(['qty' => 'Stok fisik tidak mencukupi.']);
            }

            $lot->qty_on_hand = max(0.0, $newOnHand);
            $lot->save();
        }

        return StockMovement::query()->create([
            'stock_lot_id' => $lot->id,
            'type' => $type,
            'qty' => $qty,
            'unit_cost' => $lot->unit_cost,
            'occurred_on' => $date,
            'created_by' => $user->id,
            'reference_type' => $reference !== null ? $reference::class : null,
            'reference_id' => $reference?->getKey(),
            'project_id' => $options['project_id'] ?? $lot->project_id,
            'order_item_id' => $options['order_item_id'] ?? null,
            'reversal_of_id' => $options['reversal_of_id'] ?? null,
            'notes' => $options['notes'] ?? null,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function reconcile(): array
    {
        $issues = [];

        StockLot::query()->withSum('movements as movements_total', 'qty')->chunkById(200, function ($lots) use (&$issues) {
            foreach ($lots as $lot) {
                $expectedOnHand = round((float) ($lot->movements_total ?? 0), 3);

                if (abs($expectedOnHand - round((float) $lot->qty_on_hand, 3)) > 0.0001) {
                    $issues[] = [
                        'lot_id' => $lot->id,
                        'name' => $lot->name,
                        'problem' => 'qty_on_hand',
                        'expected' => $expectedOnHand,
                        'actual' => round((float) $lot->qty_on_hand, 3),
                    ];
                }

                $expectedReserved = round((float) $lot->allocations()
                    ->where('status', AllocationStatus::Reserved->value)
                    ->sum('qty'), 3);

                if (abs($expectedReserved - round((float) $lot->qty_reserved, 3)) > 0.0001) {
                    $issues[] = [
                        'lot_id' => $lot->id,
                        'name' => $lot->name,
                        'problem' => 'qty_reserved',
                        'expected' => $expectedReserved,
                        'actual' => round((float) $lot->qty_reserved, 3),
                    ];
                }
            }
        });

        return $issues;
    }

    public function projectStockValue(int $projectId): float
    {
        return (float) DB::table('stock_lots')
            ->where('project_id', $projectId)
            ->selectRaw('COALESCE(SUM(qty_on_hand * unit_cost), 0) as total')
            ->value('total');
    }
}
