<?php

namespace App\Http\Controllers;

use App\Enums\AllocationStatus;
use App\Enums\AttachmentCategory;
use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Http\Controllers\Concerns\PaginatesLists;
use App\Http\Requests\AttachmentRequest;
use App\Http\Requests\OrderBulkRequest;
use App\Http\Requests\OrderDeliveryRequest;
use App\Http\Requests\OrderItemCheckRequest;
use App\Http\Requests\OrderRequest;
use App\Http\Requests\OrderStatusRequest;
use App\Http\Requests\ReasonRequest;
use App\Models\ActivityLog;
use App\Models\Attachment;
use App\Models\Order;
use App\Models\OrderDelivery;
use App\Models\OrderItem;
use App\Models\Project;
use App\Services\ActivityLogger;
use App\Services\AttachmentService;
use App\Services\OrderService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class OrderController extends Controller
{
    use PaginatesLists;

    public function __construct(
        private OrderService $orders,
        private AttachmentService $attachments,
        private ActivityLogger $logger,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize(Permission::OrdersView->value);

        return view('orders.index', [
            'statuses' => OrderStatus::cases(),
            'projects' => Project::query()->visibleTo($request->user())->orderBy('name')->get(['id', 'name', 'code', 'status', 'archived_at']),
            'canCreate' => $request->user()->hasPermission(Permission::OrdersManage)
                && $request->user()->hasPermission(Permission::AmountsView),
            'canSeeAmounts' => $request->user()->hasPermission(Permission::AmountsView),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        Gate::authorize(Permission::OrdersView->value);

        $perPage = $this->perPage();

        $query = Order::query()
            ->visibleTo($request->user())
            ->with(['project:id,code,name,status'])
            ->withCount([
                'items',
                'items as checked_count' => fn ($builder) => $builder->whereNotNull('checked_at'),
            ]);

        if ($search = trim((string) $request->query('search'))) {
            $query->where(function ($builder) use ($search) {
                $builder->where('code', 'like', "%{$search}%")
                    ->orWhere('invoice_code', 'like', "%{$search}%")
                    ->orWhere('company_name', 'like', "%{$search}%")
                    ->orWhere('pic_name', 'like', "%{$search}%");
            });
        }

        if ($projectId = $request->query('project_id')) {
            $query->where('project_id', $projectId);
        }

        if ($request->query('status') === 'berjalan') {
            $query->active();
        } elseif ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($request->query('cancelled') === '1') {
            $query->whereNotNull('cancelled_at');
        } elseif ($request->query('cancelled') !== 'all') {
            $query->whereNull('cancelled_at');
        }

        if ($request->user()->hasPermission(Permission::AmountsView)) {
            $query->withSum('items as total_amount', DB::raw('qty * unit_price'));
        }

        $query->withSum('items as total_qty', 'qty');

        $paginator = $this->sortList($query, ['code', 'company_name', 'pic_name', 'status'])->paginate($perPage);
        $canSeeAmounts = $request->user()->hasPermission(Permission::AmountsView);
        $user = $request->user();

        return $this->listResponse($paginator, function (Order $order) use ($canSeeAmounts, $user) {
            $row = [
                'id' => $order->id,
                'url' => route('orders.show', $order),
                'print_spk_url' => route('orders.print.spk', $order),
                'print_label_url' => route('orders.print.label', $order),
                'code' => $order->code,
                'invoice_code' => $order->invoice_code,
                'project' => $order->project?->name,
                'project_id' => $order->project_id,
                'company_name' => $order->company_name,
                'pic_name' => $order->pic_name,
                'status' => $order->status->value,
                'status_label' => $order->status->label(),
                'status_badge' => $order->status->badge(),
                'items_count' => (int) $order->items_count,
                'total_qty' => round((float) ($order->total_qty ?? 0), 3),
                'checked_count' => (int) $order->checked_count,
                'invoice_sent' => $order->invoice_sent_at !== null,
                'physical_invoice_required' => $order->physical_invoice_required,
                'physical_invoice_sent' => $order->physical_invoice_sent,
                'issue_bupot' => $order->issue_bupot,
                'is_self_pickup' => $order->is_self_pickup,
                'cancelled' => $order->isCancelled(),
                'completed' => $order->isCompleted(),
                'can_edit' => $canSeeAmounts
                    && ! $order->isCancelled()
                    && ! $order->isCompleted()
                    && $user->can('update', $order),
            ];

            if ($canSeeAmounts) {
                $goods = $order->package_price !== null && (float) $order->package_price > 0
                    ? round((float) $order->package_price * (float) ($order->package_qty ?: 1), 2)
                    : round((float) ($order->total_amount ?? 0), 2);
                $subtotal = round($goods + (float) ($order->shipping_cost ?? 0), 2);
                $tax = (float) ($order->tax_percent ?? 0) > 0
                    ? round($subtotal * (float) $order->tax_percent / 100, 2)
                    : round((float) ($order->tax_amount ?? 0), 2);
                $row['total'] = round($subtotal + $tax, 2);
            }

            return $row;
        });
    }

    public function create(Request $request, Project $project): View
    {
        Gate::authorize('view', $project);
        Gate::authorize(Permission::OrdersManage->value);
        Gate::authorize(Permission::AmountsView->value);

        return view('orders.show', [
            'order' => null,
            'project' => $project,
            'canSeeAmounts' => $request->user()->hasPermission(Permission::AmountsView),
            'canEdit' => true,
        ]);
    }

    public function show(Request $request, Order $order): View
    {
        Gate::authorize('view', $order);

        $order->load([
            'project:id,code,name,status,target_date',
            'items.checkedBy:id,name',
            'items.allocations' => fn ($allocations) => $allocations
                ->whereNull('return_id')
                ->whereIn('status', [AllocationStatus::Reserved, AllocationStatus::Issued])
                ->with('lot:id,name,unit,project_id'),
            'deliveries.attachments',
            'deliveries.creator:id,name',
        ]);

        $history = ActivityLog::query()
            ->where('subject_type', Order::class)
            ->where('subject_id', $order->id)
            ->with('user:id,name')
            ->latest('id')
            ->limit(30)
            ->get();

        $attachments = Attachment::query()
            ->where('attachable_type', Order::class)
            ->where('attachable_id', $order->id)
            ->with('uploader:id,name')
            ->get();

        return view('orders.show', [
            'order' => $order,
            'project' => $order->project,
            'history' => $history,
            'attachments' => $attachments,
            'canSeeAmounts' => $request->user()->hasPermission(Permission::AmountsView),
            'canEdit' => $request->user()->can('update', $order)
                && $request->user()->hasPermission(Permission::AmountsView)
                && ! $order->isCancelled()
                && ! $order->isCompleted(),
            'canProgress' => $request->user()->can('progress', $order)
                && ! $order->isCancelled()
                && ! $order->isCompleted(),
            'canComplete' => $request->user()->can('complete', $order)
                && ! $order->isCancelled()
                && ! $order->isCompleted(),
            'canCancel' => $request->user()->can('cancel', $order)
                && ! $order->isCancelled()
                && ! $order->isCompleted(),
            'canReopen' => $request->user()->can('reopen', $order) && $order->isCompleted(),
            'canReturn' => $order->isCompleted()
                && ! $order->project->isLocked()
                && $request->user()->hasPermission(Permission::ReturnsManage),
            'hasActiveReturn' => $order->isCompleted() && $this->orders->hasActiveCustomerReturn($order),
            'barriers' => $order->status === OrderStatus::SiapKirim && ! $order->isCancelled()
                ? $this->orders->completionBarriers($order)
                : [],
            'canAttach' => $request->user()->can('attach', $order),
            'canSeeStock' => $request->user()->hasPermission(Permission::StockView)
                || $request->user()->hasPermission(Permission::StockManage),
            'canAllocate' => $request->user()->hasPermission(Permission::StockManage)
                && ! $order->project->isLocked()
                && ! $order->isCancelled()
                && ! $order->isCompleted(),
        ]);
    }

    public function store(OrderRequest $request): JsonResponse
    {
        $data = $request->validated();
        $project = Project::query()->findOrFail($data['project_id']);

        Gate::authorize('view', $project);

        $order = $this->orders->create($project, $data, $request->user());

        return ApiResponse::success('Pesanan disimpan.', ['id' => $order->id, 'code' => $order->code, 'url' => route('orders.show', $order)], 201);
    }

    public function update(OrderRequest $request, Order $order): JsonResponse
    {
        $data = $request->validated();

        $updated = $this->orders->update($order, $data, $request->user());

        return ApiResponse::success('Pesanan diperbarui.', ['code' => $updated->code]);
    }

    public function status(OrderStatusRequest $request, Order $order): JsonResponse
    {
        $data = $request->validated();

        $this->orders->advance($order, OrderStatus::from($data['status']), $data['reason'] ?? null, $request->user());

        return ApiResponse::success('Status pesanan diperbarui.');
    }

    public function check(OrderItemCheckRequest $request, OrderItem $item): JsonResponse
    {
        $data = $request->validated();

        $item = $this->orders->check($item, (bool) $data['checked'], $request->user());

        return ApiResponse::success('Checklist diperbarui.', [
            'checked' => $item->isChecked(),
            'checked_at' => $item->checked_at?->toDateTimeString(),
        ]);
    }

    public function attach(AttachmentRequest $request, Order $order): JsonResponse
    {
        $data = $request->validated();
        $category = AttachmentCategory::from($data['category'] ?? AttachmentCategory::Spk->value);
        $label = isset($data['label']) ? trim($data['label']) : null;
        $files = [];

        if ($request->hasFile('files')) {
            $files = $request->file('files');
        } elseif ($request->hasFile('file')) {
            $files = [$request->file('file')];
        }

        $ids = [];

        foreach ($files as $file) {
            $attachment = $this->attachments->store($order, $file, $category, $request->user(), $label);
            $ids[] = $attachment->id;
        }

        $count = count($ids);

        return ApiResponse::success(
            $count > 1 ? "{$count} lampiran diunggah." : 'Lampiran diunggah.',
            ['id' => $ids[0] ?? null, 'ids' => $ids, 'count' => $count],
            201,
        );
    }

    public function storeDelivery(OrderDeliveryRequest $request, Order $order): JsonResponse
    {
        $data = $request->validated();

        $delivery = Project::writable($order->project_id, function () use ($order, $data, $request) {
            $delivery = $order->deliveries()->create([
                'courier_name' => $data['courier_name'],
                'tracking_number' => isset($data['tracking_number']) && trim((string) $data['tracking_number']) !== '' ? trim((string) $data['tracking_number']) : null,
                'shipped_date' => $data['shipped_date'] ?? null,
                'customer_shipping_cost' => (float) ($data['customer_shipping_cost'] ?? 0),
                'actual_shipping_cost' => (float) ($data['actual_shipping_cost'] ?? 0),
                'notes' => $data['notes'] ?? null,
                'created_by' => $request->user()->id,
            ]);

            $files = $request->hasFile('files')
                ? $request->file('files')
                : ($request->hasFile('file') ? [$request->file('file')] : []);

            foreach ($files as $file) {
                $this->attachments->store($delivery, $file, AttachmentCategory::BuktiKirim, $request->user());
            }

            $this->logger->log('order.delivery_created', $order, ['delivery_id' => $delivery->id, 'courier' => $delivery->courier_name], $order->project_id);

            return $delivery;
        });

        return ApiResponse::success('Detail pengiriman ditambahkan.', ['id' => $delivery->id], 201);
    }

    public function updateDelivery(OrderDeliveryRequest $request, Order $order, OrderDelivery $delivery): JsonResponse
    {
        abort_unless($delivery->order_id === $order->id, 404);
        $data = $request->validated();

        Project::writable($order->project_id, function () use ($order, $delivery, $data, $request): void {
            $payload = [
                'courier_name' => $data['courier_name'],
                'tracking_number' => isset($data['tracking_number']) && trim((string) $data['tracking_number']) !== '' ? trim((string) $data['tracking_number']) : null,
                'shipped_date' => $data['shipped_date'] ?? null,
                'notes' => $data['notes'] ?? null,
            ];

            if ($request->user()->hasPermission(Permission::AmountsView)) {
                $payload['customer_shipping_cost'] = (float) ($data['customer_shipping_cost'] ?? $delivery->customer_shipping_cost);
                $payload['actual_shipping_cost'] = (float) ($data['actual_shipping_cost'] ?? $delivery->actual_shipping_cost);
            }

            $delivery->update($payload);

            $files = $request->hasFile('files')
                ? $request->file('files')
                : ($request->hasFile('file') ? [$request->file('file')] : []);

            foreach ($files as $file) {
                $this->attachments->store($delivery, $file, AttachmentCategory::BuktiKirim, $request->user());
            }

            $this->logger->log('order.delivery_updated', $order, ['delivery_id' => $delivery->id], $order->project_id);
        });

        return ApiResponse::success('Detail pengiriman diperbarui.');
    }

    public function destroyDelivery(Request $request, Order $order, OrderDelivery $delivery): JsonResponse
    {
        abort_unless($delivery->order_id === $order->id, 404);
        abort_unless($request->user()->can('update', $order) || $request->user()->can('progress', $order), 403);

        Project::writable($order->project_id, function () use ($order, $delivery): void {
            foreach ($delivery->attachments as $attachment) {
                $this->attachments->delete($attachment);
            }

            $delivery->delete();
            $this->logger->log('order.delivery_deleted', $order, ['delivery_id' => $delivery->id], $order->project_id);
        });

        return ApiResponse::success('Detail pengiriman dihapus.');
    }

    public function printSpk(Request $request, Order $order): View
    {
        Gate::authorize('view', $order);

        $order->load(['project:id,code,name,target_date', 'items', 'deliveries']);
        $spkAttachments = Attachment::query()
            ->where('attachable_type', Order::class)
            ->where('attachable_id', $order->id)
            ->where('category', AttachmentCategory::Spk->value)
            ->get();

        return view('orders.print-spk', [
            'order' => $order,
            'spkAttachments' => $spkAttachments,
        ]);
    }

    public function printLabel(Request $request, Order $order): View
    {
        Gate::authorize('view', $order);

        $order->load(['project:id,code,name,target_date', 'items', 'deliveries']);

        return view('orders.print-label', [
            'orders' => collect([$order]),
        ]);
    }

    public function printLabels(Request $request): View
    {
        Gate::authorize(Permission::OrdersView->value);

        $ids = collect(explode(',', (string) $request->query('ids', '')))
            ->map(fn (string $id) => (int) trim($id))
            ->filter(fn (int $id) => $id > 0)
            ->values()
            ->all();

        $orders = Order::query()
            ->visibleTo($request->user())
            ->whereIn('id', $ids)
            ->with(['project:id,code,name,target_date', 'items', 'deliveries'])
            ->get();

        return view('orders.print-label', [
            'orders' => $orders,
        ]);
    }

    public function bulk(OrderBulkRequest $request): JsonResponse
    {
        $data = $request->validated();

        $orders = Order::query()->visibleTo($request->user())->whereIn('id', $data['ids'])->get();
        $processed = 0;

        foreach ($orders as $order) {
            if ($order->isCancelled() || $order->project->isLocked()) {
                continue;
            }

            if ($data['action'] === 'invoice_sent' && $request->user()->can('update', $order)) {
                $order->invoice_sent_at = $order->invoice_sent_at ?? now();
                $order->save();
                $processed++;
            } elseif ($data['action'] === 'physical_invoice_sent' && $request->user()->can('update', $order)) {
                $order->physical_invoice_sent = true;
                $order->save();
                $processed++;
            } elseif ($data['action'] === 'advance' && $request->user()->can('progress', $order)) {
                $next = $order->status->next();

                if ($next !== null && $next !== OrderStatus::Selesai) {
                    $this->orders->advance($order, $next, null, $request->user());
                    $processed++;
                }
            }
        }

        return ApiResponse::success("{$processed} pesanan diperbarui.", ['processed' => $processed]);
    }

    public function complete(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('complete', $order);

        $this->orders->complete($order, $request->user());

        return ApiResponse::success('Pesanan diselesaikan.');
    }

    public function reopen(ReasonRequest $request, Order $order): JsonResponse
    {
        $data = $request->validated();

        $this->orders->reopen($order, $data['reason'], $request->user());

        return ApiResponse::success('Pesanan dibuka kembali.');
    }

    public function cancel(ReasonRequest $request, Order $order): JsonResponse
    {
        $data = $request->validated();

        $this->orders->cancel($order, $data['reason'], $request->user());

        return ApiResponse::success('Pesanan dibatalkan.');
    }
}
