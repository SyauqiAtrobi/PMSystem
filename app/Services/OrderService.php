<?php

namespace App\Services;

use App\Enums\AllocationStatus;
use App\Enums\OrderStatus;
use App\Enums\ProjectStatus;
use App\Enums\ReturnStatus;
use App\Enums\ReturnType;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Project;
use App\Models\User;
use App\Support\PhoneNumber;
use App\Support\Qty;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function __construct(
        private DocumentNumberService $numbers,
        private StockService $stock,
        private ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Project $project, array $data, User $user): Order
    {
        return Project::writable($project->id, function () use ($project, $data, $user) {
            $order = Order::query()->create([
                'project_id' => $project->id,
                'code' => $data['code'] ?? $this->numbers->next('ORD'),
                'invoice_code' => $data['invoice_code'] ?? $this->numbers->next('INV'),
                'company_name' => $data['company_name'],
                'pic_name' => $data['pic_name'],
                'phone' => PhoneNumber::toE164($data['phone']),
                'shipping_address' => $data['shipping_address'],
                'notes' => $data['notes'] ?? null,
                'is_self_pickup' => (bool) ($data['is_self_pickup'] ?? false),
                'invoice_sent_at' => ($data['invoice_sent'] ?? false) ? now() : null,
                'physical_invoice_required' => (bool) ($data['physical_invoice_required'] ?? false),
                'physical_invoice_sent' => (bool) ($data['physical_invoice_sent'] ?? false),
                'courier_option' => isset($data['courier_option']) && trim((string) $data['courier_option']) !== '' ? trim((string) $data['courier_option']) : null,
                'issue_bupot' => (bool) ($data['issue_bupot'] ?? false),
                'package_price' => isset($data['package_price']) && $data['package_price'] !== '' ? (float) $data['package_price'] : null,
                'package_qty' => isset($data['package_qty']) && $data['package_qty'] !== '' ? Qty::round($data['package_qty']) : null,
                'shipping_cost' => (float) ($data['shipping_cost'] ?? 0),
                'tax_percent' => (float) ($data['tax_percent'] ?? 0),
                'tax_amount' => 0,
                'payment_terms' => isset($data['payment_terms']) && trim((string) $data['payment_terms']) !== '' ? trim((string) $data['payment_terms']) : null,
                'status' => OrderStatus::OrderBaru,
                'created_by' => $user->id,
            ]);

            $this->saveItems($order, $data['items'] ?? [], $user);
            $order->refresh();
            $order->tax_amount = $order->computedTaxAmount();
            $order->save();

            $this->markProjectRunningIfNotStarted($project->fresh());
            $this->logger->log('order.created', $order, ['code' => $order->code], $project->id);

            return $order->fresh(['items']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Order $order, array $data, User $user): Order
    {
        return Project::writable($order->project_id, function () use ($order, $data, $user) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($order->isCancelled()) {
                throw ValidationException::withMessages(['order' => 'Pesanan yang dibatalkan tidak dapat diubah.']);
            }

            if ($order->completed_at !== null) {
                throw ValidationException::withMessages(['order' => 'Pesanan Selesai harus dibuka kembali sebelum diubah.']);
            }

            $order->fill([
                'company_name' => $data['company_name'] ?? $order->company_name,
                'pic_name' => $data['pic_name'] ?? $order->pic_name,
                'phone' => isset($data['phone']) ? PhoneNumber::toE164($data['phone']) : $order->phone,
                'shipping_address' => $data['shipping_address'] ?? $order->shipping_address,
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $order->notes,
                'is_self_pickup' => (bool) ($data['is_self_pickup'] ?? $order->is_self_pickup),
                'physical_invoice_required' => array_key_exists('physical_invoice_required', $data)
                    ? (bool) $data['physical_invoice_required']
                    : $order->physical_invoice_required,
                'physical_invoice_sent' => array_key_exists('physical_invoice_sent', $data)
                    ? (bool) $data['physical_invoice_sent']
                    : $order->physical_invoice_sent,
                'courier_option' => array_key_exists('courier_option', $data)
                    ? (trim((string) $data['courier_option']) !== '' ? trim((string) $data['courier_option']) : null)
                    : $order->courier_option,
                'issue_bupot' => array_key_exists('issue_bupot', $data)
                    ? (bool) $data['issue_bupot']
                    : $order->issue_bupot,
                'package_price' => array_key_exists('package_price', $data)
                    ? ($data['package_price'] !== null && $data['package_price'] !== '' ? (float) $data['package_price'] : null)
                    : $order->package_price,
                'package_qty' => array_key_exists('package_qty', $data)
                    ? ($data['package_qty'] !== null && $data['package_qty'] !== '' ? Qty::round($data['package_qty']) : null)
                    : $order->package_qty,
                'shipping_cost' => array_key_exists('shipping_cost', $data)
                    ? (float) ($data['shipping_cost'] ?? 0)
                    : $order->shipping_cost,
                'tax_percent' => array_key_exists('tax_percent', $data)
                    ? (float) ($data['tax_percent'] ?? 0)
                    : $order->tax_percent,
                'payment_terms' => array_key_exists('payment_terms', $data)
                    ? (trim((string) $data['payment_terms']) !== '' ? trim((string) $data['payment_terms']) : null)
                    : $order->payment_terms,
            ]);

            if (isset($data['invoice_sent'])) {
                $order->invoice_sent_at = $data['invoice_sent'] ? ($order->invoice_sent_at ?? now()) : null;
            }

            if (isset($data['code']) && trim((string) $data['code']) !== '' && trim((string) $data['code']) !== $order->code) {
                $newCode = trim((string) $data['code']);
                $exists = Order::query()->where('code', $newCode)
                    ->whereKeyNot($order->id)->exists();

                if ($exists) {
                    throw ValidationException::withMessages(['code' => 'Kode pesanan sudah dipakai.']);
                }

                $order->code = $newCode;
            }

            if (isset($data['invoice_code']) && trim((string) $data['invoice_code']) !== '' && trim((string) $data['invoice_code']) !== $order->invoice_code) {
                $newInvoiceCode = trim((string) $data['invoice_code']);
                $exists = Order::query()->where('invoice_code', $newInvoiceCode)
                    ->whereKeyNot($order->id)->exists();

                if ($exists) {
                    throw ValidationException::withMessages(['invoice_code' => 'Kode invoice sudah dipakai.']);
                }

                $order->invoice_code = $newInvoiceCode;
            }

            $order->save();

            if (array_key_exists('items', $data)) {
                $this->saveItems($order, $data['items'], $user);
            }

            $order->refresh();
            $order->tax_amount = $order->computedTaxAmount();
            $order->save();

            $this->logger->log('order.updated', $order, [], $order->project_id);

            return $order->fresh(['items']);
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function saveItems(Order $order, array $items, User $user): void
    {
        $keptIds = [];

        foreach ($items as $payload) {
            $item = null;

            if (! empty($payload['id'])) {
                $item = OrderItem::query()->where('order_id', $order->id)->find($payload['id']);

                if ($item === null) {
                    throw ValidationException::withMessages(['items' => 'Item pesanan tidak ditemukan pada pesanan ini.']);
                }
            }

            $attributes = [
                'name' => $payload['name'],
                'unit' => $payload['unit'] ?? 'pcs',
                'qty' => Qty::round($payload['qty']),
                'unit_price' => isset($payload['unit_price']) && $payload['unit_price'] !== '' ? (float) $payload['unit_price'] : 0,
                'tracks_stock' => (bool) ($payload['tracks_stock'] ?? true),
                'notes' => $payload['notes'] ?? null,
                'source' => $payload['source'] ?? 'manual',
            ];

            if ($item === null) {
                $item = $order->items()->create($attributes);
            } else {
                $item->fill($attributes);
                $item->save();
            }

            $keptIds[] = $item->id;
            $this->releaseExcessAllocations($item->fresh());
        }

        $removed = $order->items()->whereNotIn('id', $keptIds)->get();

        foreach ($removed as $item) {
            if ($item->allocations()->whereIn('status', [AllocationStatus::Reserved->value, AllocationStatus::Issued->value])->exists()) {
                throw ValidationException::withMessages([
                    'items' => 'Item yang memiliki alokasi tidak dapat dihapus. Lepas alokasinya dahulu.',
                ]);
            }

            $item->delete();
        }

        unset($user);
    }

    private function releaseExcessAllocations(OrderItem $item): void
    {
        $allocated = $item->allocatedQty();
        $excess = $allocated - $item->qty;

        if ($excess <= 0) {
            return;
        }

        $allocations = $item->allocations()
            ->where('status', AllocationStatus::Reserved->value)
            ->orderByDesc('id')
            ->lockForUpdate()
            ->get();

        foreach ($allocations as $allocation) {
            if ($excess <= 0) {
                break;
            }

            $released = min($excess, $allocation->qty);
            $this->stock->release($allocation, $released);
            $excess -= $released;
        }
    }

    public function check(OrderItem $item, bool $checked, User $user): OrderItem
    {
        return Project::writable($item->order->project_id, function () use ($item, $checked, $user) {
            $order = Order::query()->lockForUpdate()->findOrFail($item->order_id);

            if ($order->isCancelled()) {
                throw ValidationException::withMessages(['item' => 'Pesanan sudah dibatalkan.']);
            }

            if ($order->status === OrderStatus::Selesai || $order->status === OrderStatus::Retur) {
                throw ValidationException::withMessages(['item' => 'Pesanan terkunci. Buka kembali untuk mengubah checklist.']);
            }

            $item->checked_at = $checked ? now() : null;
            $item->checked_by = $checked ? $user->id : null;
            $item->save();

            $this->logger->log('order.item_checked', $item, ['checked' => $checked], $order->project_id);

            return $item;
        });
    }

    public function advance(Order $order, OrderStatus $target, ?string $reason, User $user): Order
    {
        return Project::writable($order->project_id, function () use ($order, $target, $reason) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($order->isCancelled()) {
                throw ValidationException::withMessages(['status' => 'Pesanan sudah dibatalkan.']);
            }

            if ($order->status === OrderStatus::Selesai || $order->status === OrderStatus::Retur) {
                throw ValidationException::withMessages(['status' => 'Pesanan terkunci. Buka kembali terlebih dahulu.']);
            }

            if ($target === OrderStatus::Selesai) {
                throw ValidationException::withMessages(['status' => 'Gunakan aksi Selesaikan pesanan.']);
            }

            if ($target === OrderStatus::Retur) {
                throw ValidationException::withMessages(['status' => 'Status Retur dibuat otomatis oleh retur pelanggan.']);
            }

            $next = $order->status->next();
            $previous = $order->status->previous();

            if ($target === $next) {
                $order->status = $target;
            } elseif ($target === $previous) {
                if ($reason === null || trim($reason) === '') {
                    throw ValidationException::withMessages(['reason' => 'Alasan wajib diisi saat memundurkan status.']);
                }

                $order->status = $target;
            } else {
                throw ValidationException::withMessages([
                    'status' => 'Status hanya dapat maju satu langkah atau mundur satu langkah dengan alasan.',
                ]);
            }

            $order->save();
            $this->markProjectRunningIfNotStarted($order->project);
            $this->logger->log('order.status', $order, ['status' => $target->value, 'reason' => $reason], $order->project_id);

            return $order;
        });
    }

    private function markProjectRunningIfNotStarted(?Project $project): void
    {
        if ($project !== null && $project->status === ProjectStatus::BelumDimulai) {
            $project->status = ProjectStatus::Berjalan;
            $project->save();
        }
    }

    /**
     * Hal yang masih menghalangi penyelesaian (BR-05).
     *
     * @return array<int, array{item_id: int, message: string}>
     */
    public function completionBarriers(Order $order): array
    {
        $barriers = [];

        foreach ($order->items as $item) {
            if (! $item->isChecked()) {
                $barriers[] = ['item_id' => $item->id, 'message' => 'Item "'.$item->name.'" belum dicentang.'];
            }

            $allocated = $item->tracks_stock ? $item->allocatedQty() : $item->qty;

            if ($allocated < $item->qty) {
                $barriers[] = ['item_id' => $item->id, 'message' => 'Item "'.$item->name.'" baru teralokasi '.$allocated.' dari '.$item->qty.'.'];
            }
        }

        return $barriers;
    }

    public function hasActiveCustomerReturn(Order $order): bool
    {
        return $order->returns()
            ->where('type', ReturnType::Customer->value)
            ->where('returns.status', '!=', ReturnStatus::Dibatalkan->value)
            ->exists();
    }

    public function complete(Order $order, User $user): Order
    {
        return Project::writable($order->project_id, function () use ($order, $user) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            $order->load('items.allocations');

            if ($order->isCancelled()) {
                throw ValidationException::withMessages(['order' => 'Pesanan dibatalkan tidak dapat diselesaikan.']);
            }

            if ($order->completed_at !== null) {
                throw ValidationException::withMessages(['order' => 'Pesanan sudah selesai.']);
            }

            if ($order->status !== OrderStatus::SiapKirim) {
                throw ValidationException::withMessages([
                    'order' => 'Pesanan hanya dapat diselesaikan dari status Siap Kirim.',
                ]);
            }

            $barriers = array_column($this->completionBarriers($order), 'message');

            if ($barriers !== []) {
                throw ValidationException::withMessages(['order' => $barriers]);
            }

            foreach ($order->items as $item) {
                foreach ($item->allocations()->where('status', AllocationStatus::Reserved->value)->get() as $allocation) {
                    $this->stock->issue($allocation, now()->toDateString(), $user);
                }
            }

            $order->status = OrderStatus::Selesai;
            $order->completed_at = now();
            $order->save();

            $this->logger->log('order.completed', $order, ['completed_at' => $order->completed_at?->toDateTimeString()], $order->project_id);

            return $order->fresh(['items']);
        });
    }

    public function reopen(Order $order, string $reason, User $user): Order
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Alasan wajib diisi.']);
        }

        return Project::writable($order->project_id, function () use ($order, $reason, $user) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($order->completed_at === null) {
                throw ValidationException::withMessages(['order' => 'Pesanan belum selesai.']);
            }

            if ($this->hasActiveCustomerReturn($order)) {
                throw ValidationException::withMessages([
                    'order' => 'Pesanan memiliki retur pelanggan sehingga tidak dapat dibuka kembali.',
                ]);
            }

            foreach ($order->items as $item) {
                foreach ($item->allocations()->where('status', AllocationStatus::Issued->value)->get() as $allocation) {
                    $this->stock->reverseIssue($allocation, $user);
                }
            }

            $order->status = OrderStatus::SiapKirim;
            $order->completed_at = null;
            $order->save();

            $this->logger->log('order.reopened', $order, ['reason' => $reason], $order->project_id);

            return $order->fresh(['items']);
        });
    }

    public function cancel(Order $order, string $reason, User $user): Order
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Alasan pembatalan wajib diisi.']);
        }

        return Project::writable($order->project_id, function () use ($order, $reason) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($order->isCancelled()) {
                throw ValidationException::withMessages(['order' => 'Pesanan sudah dibatalkan.']);
            }

            if ($order->completed_at !== null) {
                throw ValidationException::withMessages([
                    'order' => 'Pesanan Selesai harus dibuka kembali sebelum dibatalkan.',
                ]);
            }

            foreach ($order->items as $item) {
                foreach ($item->allocations()->where('status', AllocationStatus::Reserved->value)->get() as $allocation) {
                    $this->stock->release($allocation);
                }
            }

            $order->cancelled_at = now();
            $order->cancel_reason = $reason;
            $order->save();

            $this->logger->log('order.cancelled', $order, ['reason' => $reason], $order->project_id);

            return $order->fresh(['items']);
        });
    }
}
