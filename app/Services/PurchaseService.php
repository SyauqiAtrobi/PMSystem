<?php

namespace App\Services;

use App\Enums\AttachmentCategory;
use App\Enums\ExpenseCategory;
use App\Models\Expense;
use App\Models\ExpenseItem;
use App\Models\OrderItem;
use App\Models\Project;
use App\Models\Setting;
use App\Models\User;
use App\Support\Qty;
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
    public function create(?Project $project, array $data, User $user): Expense
    {
        $category = ExpenseCategory::tryFrom((string) ($data['category'] ?? ExpenseCategory::Proyek->value)) ?? ExpenseCategory::Proyek;
        $items = $this->normaliseItems($project, $category, $data['items'] ?? []);
        $shippingCost = round((float) ($data['shipping_cost'] ?? 0), 2);
        $discountAmount = round((float) ($data['discount_amount'] ?? 0), 2);
        $amount = $this->resolveAmount($items, $data['amount'] ?? null, $shippingCost, $discountAmount);
        $this->assertItemsWithinAmount($items, $amount, $discountAmount);

        $dpPercent = isset($data['dp_percentage']) && $data['dp_percentage'] !== '' ? round((float) $data['dp_percentage'], 2) : null;
        $dpAmount = $dpPercent !== null && $dpPercent > 0 ? round($amount * $dpPercent / 100, 2) : null;

        return Project::writable($project?->id, function () use ($project, $category, $data, $user, $items, $amount, $shippingCost, $discountAmount, $dpPercent, $dpAmount) {
            $expense = Expense::query()->create([
                'code' => $this->numbers->next('EXP'),
                'project_id' => $project?->id,
                'category' => $category,
                'expense_date' => $data['expense_date'],
                'amount' => $amount,
                'shipping_cost' => $shippingCost,
                'discount_amount' => $discountAmount,
                'dp_percentage' => $dpPercent,
                'dp_amount' => $dpAmount,
                'description' => $data['description'],
                'created_by' => $user->id,
            ]);

            foreach ($items as $item) {
                $expense->items()->create($item);
            }

            if (isset($data['file'])) {
                $this->attachments->store($expense, $data['file'], AttachmentCategory::Nota, $user);
            }

            $this->logger->log('expense.created', $expense, ['amount' => (float) $expense->amount], $project?->id);

            return $expense->fresh(['items']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Expense $expense, array $data, User $user): Expense
    {
        $category = isset($data['category'])
            ? (ExpenseCategory::tryFrom((string) $data['category']) ?? $expense->category ?? ExpenseCategory::Proyek)
            : ($expense->category ?? ExpenseCategory::Proyek);
        $project = array_key_exists('project_id', $data)
            ? ($data['project_id'] !== null ? Project::query()->find($data['project_id']) : null)
            : $expense->project;

        $items = $this->normaliseItems($project, $category, $data['items'] ?? []);
        $shippingCost = array_key_exists('shipping_cost', $data) ? round((float) ($data['shipping_cost'] ?? 0), 2) : (float) $expense->shipping_cost;
        $discountAmount = array_key_exists('discount_amount', $data) ? round((float) ($data['discount_amount'] ?? 0), 2) : (float) $expense->discount_amount;
        $rawAmount = array_key_exists('amount', $data) ? $data['amount'] : ($items === [] ? $expense->amount : null);
        $amount = $this->resolveAmount($items, $rawAmount, $shippingCost, $discountAmount);
        $this->assertItemsWithinAmount($items, $amount, $discountAmount);

        $dpPercent = array_key_exists('dp_percentage', $data)
            ? ($data['dp_percentage'] !== null && $data['dp_percentage'] !== '' ? round((float) $data['dp_percentage'], 2) : null)
            : ($expense->dp_percentage !== null ? (float) $expense->dp_percentage : null);
        $dpAmount = $dpPercent !== null && $dpPercent > 0 ? round($amount * $dpPercent / 100, 2) : null;

        return Project::writable($project?->id ?? $expense->project_id, function () use ($expense, $project, $category, $data, $amount, $shippingCost, $discountAmount, $dpPercent, $dpAmount, $items) {
            $expense = Expense::query()->lockForUpdate()->findOrFail($expense->id);

            if ($expense->isVoided()) {
                throw ValidationException::withMessages(['expense' => 'Pengeluaran sudah dibatalkan.']);
            }

            $expense->fill([
                'project_id' => $project?->id,
                'category' => $category,
                'expense_date' => $data['expense_date'] ?? $expense->expense_date,
                'amount' => $amount,
                'shipping_cost' => $shippingCost,
                'discount_amount' => $discountAmount,
                'dp_percentage' => $dpPercent,
                'dp_amount' => $dpAmount,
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
                    $settled = round($existing->receivedQty() + $existing->undeliveredQty(), 3);

                    if ($settled > $payload['qty'] + 0.0001) {
                        throw ValidationException::withMessages([
                            'items' => "Qty \"{$existing->name}\" tidak boleh di bawah jumlah yang sudah diterima atau diretur (".Qty::format($settled).').',
                        ]);
                    }

                    if ($existing->isPriceLocked()
                        && abs((float) $payload['unit_price'] - (float) $existing->unit_price) > 0.001) {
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
        $received = round((float) $purchases->sum(fn (ExpenseItem $purchase) => $purchase->receivedQty()), 3);

        $allocated = $item->allocatedQty();
        $incoming = round((float) $purchases->sum(fn (ExpenseItem $purchase) => $purchase->remainingQty()), 3);
        $covered = max($received, $allocated);
        $need = max(0.0, round((float) $item->qty - $covered, 3));
        $exactNeed = max(0.0, round($need - $incoming, 3));

        return [
            'item_qty' => (float) $item->qty,
            'received' => $received,
            'incoming' => $incoming,
            'allocated' => $allocated,
            'need' => $need,
            'exact_need' => $exactNeed,
            'reserve' => $reserve,
            'reserve_covered' => min($reserve, max(0.0, round($covered - (float) $item->qty, 3))),
            'suggested' => max(0.0, round((float) $item->qty + $reserve - $covered - $incoming, 3)),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function normaliseItems(?Project $project, ExpenseCategory $category, array $items): array
    {
        $normalised = [];

        foreach ($items as $item) {
            if (trim((string) ($item['name'] ?? '')) === '') {
                continue;
            }

            $qty = Qty::round($item['qty'] ?? 0);

            if ($qty <= 0) {
                throw ValidationException::withMessages(['items' => 'Qty rincian harus lebih dari 0.']);
            }

            $unitPrice = (float) ($item['unit_price'] ?? 0);

            if ($unitPrice < 0) {
                throw ValidationException::withMessages(['items' => 'Harga satuan tidak boleh negatif.']);
            }

            $itemProjectId = isset($item['project_id']) && $item['project_id'] !== ''
                ? (int) $item['project_id']
                : $project?->id;

            $orderItemId = $item['order_item_id'] ?? null;

            if ($orderItemId !== null && $orderItemId !== '') {
                $orderItem = OrderItem::query()->with('order')->find($orderItemId);

                if ($orderItem === null) {
                    throw ValidationException::withMessages(['items' => 'Item pesanan tidak ditemukan.']);
                }

                if ($itemProjectId !== null && $orderItem->order->project_id !== $itemProjectId) {
                    throw ValidationException::withMessages([
                        'items' => 'Item pesanan harus berasal dari proyek yang sama.',
                    ]);
                }

                $itemProjectId ??= $orderItem->order->project_id;
            } else {
                $orderItemId = null;
            }

            if ($category === ExpenseCategory::MultiProyek && $itemProjectId !== null) {
                $targetProject = Project::query()->find($itemProjectId);

                if ($targetProject?->isLocked()) {
                    throw ValidationException::withMessages([
                        'items' => "Proyek \"{$targetProject->name}\" sudah selesai atau dibatalkan.",
                    ]);
                }
            }

            $normalised[] = [
                'id' => $item['id'] ?? null,
                'project_id' => $itemProjectId,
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
    private function resolveAmount(array $items, mixed $rawAmount, float $shippingCost, float $discountAmount): float
    {
        $itemsTotal = 0.0;

        foreach ($items as $item) {
            $itemsTotal += (float) $item['qty'] * (float) $item['unit_price'];
        }

        if ($rawAmount !== null && $rawAmount !== '') {
            return round((float) $rawAmount, 2);
        }

        return round(max(0.0, $itemsTotal + $shippingCost - $discountAmount), 2);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function assertItemsWithinAmount(array $items, float $amount, float $discountAmount = 0.0): void
    {
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Grand total pengeluaran harus lebih dari 0.']);
        }

        $total = 0.0;

        foreach ($items as $item) {
            $total += (float) $item['qty'] * (float) $item['unit_price'];
        }

        if (($total - $discountAmount) > $amount + 0.01) {
            throw ValidationException::withMessages([
                'items' => 'Total rincian melebihi nominal nota.',
            ]);
        }
    }
}
