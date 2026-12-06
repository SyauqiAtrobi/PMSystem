<?php

namespace App\Services;

use App\Enums\AttachmentCategory;
use App\Models\Expense;
use App\Models\ExpenseItem;
use App\Models\OrderItem;
use App\Models\Project;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class PurchaseService
{
    public function __construct(
        private DocumentNumberService $numbers,
        private ActivityLogger $logger,
        private AttachmentService $attachments,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Project $project, array $data, User $user): Expense
    {
        $items = $this->normaliseItems($project, $data['items'] ?? []);
        $this->assertItemsWithinAmount($items, (float) $data['amount']);

        return Project::writable($project->id, function () use ($project, $data, $user, $items) {
            $expense = Expense::query()->create([
                'code' => $this->numbers->next('EXP'),
                'project_id' => $project->id,
                'expense_date' => $data['expense_date'],
                'amount' => $data['amount'],
                'description' => $data['description'],
                'created_by' => $user->id,
            ]);

            foreach ($items as $item) {
                $expense->items()->create($item);
            }

            if (isset($data['file'])) {
                $this->attachments->store($expense, $data['file'], AttachmentCategory::Nota, $user);
            }

            $this->logger->log('expense.created', $expense, ['amount' => (float) $expense->amount], $project->id);

            return $expense->fresh(['items']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Expense $expense, array $data, User $user): Expense
    {
        $items = $this->normaliseItems($expense->project, $data['items'] ?? []);
        $amount = (float) ($data['amount'] ?? $expense->amount);
        $this->assertItemsWithinAmount($items, $amount);

        return Project::writable($expense->project_id, function () use ($expense, $data, $amount, $items) {
            $expense = Expense::query()->lockForUpdate()->findOrFail($expense->id);

            if ($expense->isVoided()) {
                throw ValidationException::withMessages(['expense' => 'Pengeluaran sudah dibatalkan.']);
            }

            $expense->fill([
                'expense_date' => $data['expense_date'] ?? $expense->expense_date,
                'amount' => $amount,
                'description' => $data['description'] ?? $expense->description,
            ]);
            $expense->save();

            $keptIds = [];

            foreach ($items as $payload) {
                $existing = null;

                if (! empty($payload['id'])) {
                    $existing = ExpenseItem::query()->where('expense_id', $expense->id)->find($payload['id']);

                    if ($existing === null) {
                        throw ValidationException::withMessages(['items' => 'Rincian tidak ditemukan pada pengeluaran ini.']);
                    }
                }

                if ($existing !== null) {
                    $settled = $existing->receivedQty() + $existing->undeliveredQty();

                    if ($payload['qty'] < $settled) {
                        throw ValidationException::withMessages([
                            'items' => "Qty \"{$existing->name}\" tidak boleh di bawah jumlah yang sudah diterima atau diretur ({$settled}).",
                        ]);
                    }

                    if ($existing->isPriceLocked()
                        && (float) $payload['unit_price'] !== (float) $existing->unit_price) {
                        throw ValidationException::withMessages([
                            'items' => "Harga \"{$existing->name}\" terkunci karena lot sudah dipakai.",
                        ]);
                    }
                } else {
                    $existing = $expense->items()->create($payload);
                }

                $existing->fill($payload);
                $existing->save();
                $existing->lot?->update(['unit_cost' => $existing->unit_price]);
                $keptIds[] = $existing->id;
            }

            $removed = $expense->items()->whereNotIn('id', $keptIds)->get();

            foreach ($removed as $item) {
                if ($item->receipts()->exists()) {
                    throw ValidationException::withMessages([
                        'items' => "Rincian \"{$item->name}\" sudah memiliki penerimaan sehingga tidak dapat dihapus.",
                    ]);
                }

                if ($item->lot !== null && $item->lot->movements()->exists()) {
                    throw ValidationException::withMessages([
                        'items' => "Rincian \"{$item->name}\" sudah dipakai stok sehingga tidak dapat dihapus.",
                    ]);
                }

                $item->delete();
            }

            $this->logger->log('expense.updated', $expense, ['amount' => $amount], $expense->project_id);

            return $expense->fresh(['items']);
        });
    }

    public function void(Expense $expense, string $reason, User $user): Expense
    {
        return Project::writable($expense->project_id, function () use ($expense, $reason, $user) {
            if (trim($reason) === '') {
                throw ValidationException::withMessages(['reason' => 'Alasan pembatalan wajib diisi.']);
            }

            $expense = Expense::query()->lockForUpdate()->findOrFail($expense->id);

            if ($expense->isVoided()) {
                throw ValidationException::withMessages(['expense' => 'Pengeluaran sudah dibatalkan.']);
            }

            if ($expense->hasActiveReceipt()) {
                throw ValidationException::withMessages([
                    'expense' => 'Pengeluaran memiliki penerimaan aktif sehingga tidak dapat dibatalkan.',
                ]);
            }

            $expense->voided_at = now();
            $expense->voided_by = $user->id;
            $expense->void_reason = $reason;
            $expense->save();

            $this->logger->log('expense.voided', $expense, ['reason' => $reason], $expense->project_id);

            return $expense;
        }, 3);
    }

    /**
     * @return array<string, int|float>
     */
    public function suggestion(OrderItem $item): array
    {
        $reserve = Setting::stockReserve();
        $purchases = ExpenseItem::query()->where('order_item_id', $item->id)
            ->whereHas('expense', fn ($query) => $query->whereNull('voided_at'))
            ->get();
        $received = (int) $purchases->sum(fn (ExpenseItem $purchase) => $purchase->receivedQty());

        $allocated = $item->allocatedQty();
        $incoming = (int) $purchases->sum(fn (ExpenseItem $purchase) => $purchase->remainingQty());
        $covered = max($received, $allocated);
        $need = max(0, $item->qty - $covered);

        return [
            'item_qty' => $item->qty,
            'received' => $received,
            'incoming' => $incoming,
            'allocated' => $allocated,
            'need' => $need,
            'reserve' => $reserve,
            'reserve_covered' => min($reserve, max(0, $covered - $item->qty)),
            'suggested' => max(0, $item->qty + $reserve - $covered - $incoming),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function normaliseItems(Project $project, array $items): array
    {
        $normalised = [];

        foreach ($items as $item) {
            if (trim((string) ($item['name'] ?? '')) === '') {
                continue;
            }

            $qty = (int) ($item['qty'] ?? 0);

            if ($qty <= 0) {
                throw ValidationException::withMessages(['items' => 'Qty rincian harus lebih dari 0.']);
            }

            $unitPrice = (float) ($item['unit_price'] ?? 0);

            if ($unitPrice < 0) {
                throw ValidationException::withMessages(['items' => 'Harga satuan tidak boleh negatif.']);
            }

            $orderItemId = $item['order_item_id'] ?? null;

            if ($orderItemId !== null && $orderItemId !== '') {
                $orderItem = OrderItem::query()->with('order')->find($orderItemId);

                if ($orderItem === null || $orderItem->order->project_id !== $project->id) {
                    throw ValidationException::withMessages([
                        'items' => 'Item pesanan harus berasal dari proyek yang sama.',
                    ]);
                }
            } else {
                $orderItemId = null;
            }

            $normalised[] = [
                'id' => $item['id'] ?? null,
                'order_item_id' => $orderItemId,
                'name' => $item['name'],
                'unit' => $item['unit'] ?? 'pcs',
                'qty' => $qty,
                'unit_price' => $unitPrice,
            ];
        }

        return $normalised;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function assertItemsWithinAmount(array $items, float $amount): void
    {
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Nominal nota harus lebih dari 0.']);
        }

        $total = 0.0;

        foreach ($items as $item) {
            $total += (float) $item['qty'] * (float) $item['unit_price'];
        }

        if ($total > $amount + 0.001) {
            throw ValidationException::withMessages([
                'items' => 'Total rincian melebihi nominal nota.',
            ]);
        }
    }
}
