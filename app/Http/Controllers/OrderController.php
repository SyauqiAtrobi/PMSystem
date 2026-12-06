<?php

namespace App\Http\Controllers;

use App\Enums\AllocationStatus;
use App\Enums\AttachmentCategory;
use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Http\Controllers\Concerns\PaginatesLists;
use App\Http\Requests\AttachmentRequest;
use App\Http\Requests\OrderItemCheckRequest;
use App\Http\Requests\OrderRequest;
use App\Http\Requests\OrderStatusRequest;
use App\Http\Requests\ReasonRequest;
use App\Models\ActivityLog;
use App\Models\Attachment;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Project;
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

        $paginator = $this->sortList($query, ['code', 'company_name', 'pic_name', 'status'])->paginate($perPage);
        $canSeeAmounts = $request->user()->hasPermission(Permission::AmountsView);
        $user = $request->user();

        return $this->listResponse($paginator, function (Order $order) use ($canSeeAmounts, $user) {
            $row = [
                'id' => $order->id,
                'url' => route('orders.show', $order),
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
                'checked_count' => (int) $order->checked_count,
                'invoice_sent' => $order->invoice_sent_at !== null,
                'is_self_pickup' => $order->is_self_pickup,
                'cancelled' => $order->isCancelled(),
                'completed' => $order->isCompleted(),
                'can_edit' => $canSeeAmounts
                    && ! $order->isCancelled()
                    && ! $order->isCompleted()
                    && $user->can('update', $order),
            ];

            if ($canSeeAmounts) {
                $row['total'] = round((float) ($order->total_amount ?? 0), 2);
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
            'project:id,code,name,status',
            'items.checkedBy:id,name',
            'items.allocations' => fn ($allocations) => $allocations
                ->whereNull('return_id')
                ->whereIn('status', [AllocationStatus::Reserved, AllocationStatus::Issued])
                ->with('lot:id,name,unit,project_id'),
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

        $this->orders->update($order, $data, $request->user());

        return ApiResponse::success('Pesanan diperbarui.');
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

        $attachment = $this->attachments->store(
            $order,
            $data['file'],
            AttachmentCategory::from($data['category'] ?? AttachmentCategory::Spk->value),
            $request->user(),
            isset($data['label']) ? trim($data['label']) : null,
        );

        return ApiResponse::success('Lampiran diunggah.', ['id' => $attachment->id], 201);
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
