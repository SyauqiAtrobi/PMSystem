<?php

namespace App\Http\Controllers;

use App\Enums\AttachmentCategory;
use App\Enums\Permission;
use App\Enums\RefundStatus;
use App\Enums\ReturnResolution;
use App\Enums\ReturnStatus;
use App\Enums\ReturnType;
use App\Http\Controllers\Concerns\HidesAmounts;
use App\Http\Controllers\Concerns\PaginatesLists;
use App\Http\Requests\AttachmentRequest;
use App\Http\Requests\ReasonRequest;
use App\Http\Requests\ReturnRequest;
use App\Http\Requests\ReturnUpdateRequest;
use App\Models\ExpenseItem;
use App\Models\OrderItem;
use App\Models\Project;
use App\Models\StockLot;
use App\Models\StockReturn;
use App\Services\AttachmentService;
use App\Services\ReturnService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ReturnController extends Controller
{
    use HidesAmounts, PaginatesLists;

    public function __construct(private ReturnService $returns, private AttachmentService $attachments) {}

    public function index(Request $request): View
    {
        Gate::any([Permission::ReturnsManage->value, Permission::RefundsManage->value]) ?: abort(403);

        return view('returns.index', [
            'projects' => Project::query()->visibleTo($request->user())
                ->whereNull('archived_at')
                ->orderBy('name')
                ->get(['id', 'name', 'code', 'status']),
            'canReturns' => $request->user()->hasPermission(Permission::ReturnsManage),
            'canRefunds' => $request->user()->hasPermission(Permission::RefundsManage),
            'canSeeAmounts' => $request->user()->hasPermission(Permission::AmountsView),
        ]);
    }

    /**
     * Barang yang dapat diretur pada satu proyek, beserta batas qty-nya.
     */
    public function options(Request $request, Project $project): JsonResponse
    {
        Gate::authorize(Permission::ReturnsManage->value);
        abort_unless($project->isVisibleTo($request->user()), 403);

        $canSeeAmounts = $this->canSeeAmounts($request);

        if ($request->query('type') === ReturnType::Customer->value) {
            $items = OrderItem::query()
                ->with('order:id,code,company_name')
                ->whereHas('order', fn ($order) => $order
                    ->where('project_id', $project->id)
                    ->whereNull('cancelled_at')
                    ->whereNotNull('completed_at'))
                ->orderByDesc('order_id')
                ->get()
                ->map(fn (OrderItem $item) => [
                    'id' => $item->id,
                    'label' => $item->order->code.' · '.$item->name,
                    'unit' => $item->unit,
                    'available' => $this->returns->returnableQty($item),
                    'undelivered' => 0,
                    'unit_price' => (float) $item->unit_price,
                ]);
        } else {
            $items = ExpenseItem::query()
                ->with(['expense:id,code', 'lot'])
                ->whereHas('expense', fn ($expense) => $expense->where('project_id', $project->id)->whereNull('voided_at'))
                ->orderByDesc('id')
                ->get()
                ->map(fn (ExpenseItem $item) => [
                    'id' => $item->id,
                    'label' => $item->expense->code.' · '.$item->name,
                    'unit' => $item->unit,
                    'available' => $item->lot?->available() ?? 0,
                    'undelivered' => $item->remainingQty(),
                    'unit_price' => (float) ($item->lot?->unit_cost ?? $item->unit_price),
                ]);
        }

        return ApiResponse::success('Barang yang dapat diretur dimuat.', [
            'items' => $items
                ->filter(fn (array $item) => $item['available'] > 0 || $item['undelivered'] > 0)
                ->map(fn (array $item) => $this->hideAmounts($canSeeAmounts, $item, ['unit_price']))
                ->values(),
        ]);
    }

    public function show(Request $request, StockReturn $return): View
    {
        Gate::authorize('view', $return);

        $user = $request->user();
        $return->load([
            'project', 'expenseItem.expense', 'orderItem.order', 'lot', 'attachments.uploader:id,name',
            'refunds.attachments.uploader:id,name', 'replacementAllocations.lot', 'replacementReceipts.receivedBy:id,name',
        ]);
        $editable = $return->isOpen() && ! $return->project->isLocked();
        $isCustomer = $return->type === ReturnType::Customer;
        $replacementLeft = $return->resolution === ReturnResolution::Penggantian && ! $return->is_undelivered
            ? $return->qty - $return->replacedQty()
            : 0;
        $canReplace = $editable && $replacementLeft > 0 && $user->hasPermission($isCustomer ? Permission::StockManage : Permission::ReceiptsRecord);

        return view('returns.show', [
            'return' => $return,
            'isCustomer' => $isCustomer,
            'editable' => $editable,
            'replacementLeft' => $replacementLeft,
            'canReplace' => $canReplace,
            'canUndoReplacement' => $editable && $user->hasPermission($isCustomer ? Permission::StockManage : Permission::ReceiptsRecord),
            'lots' => $canReplace && $isCustomer ? StockLot::query()
                ->where(fn ($lot) => $lot->whereNull('project_id')->orWhere('project_id', $return->project_id))
                ->whereColumn('qty_on_hand', '>', 'qty_reserved')
                ->orderByRaw('name = ? desc', [$return->orderItem->name])
                ->orderBy('id')
                ->get() : collect(),
            'barrier' => $editable ? $this->returns->closingBarrier($return) : null,
            'refundLeft' => max(0, round($return->refundLimit() - (float) $return->refunds->where('status', '!=', RefundStatus::Dibatalkan)->sum('amount'), 2)),
            'canRefunds' => $user->hasPermission(Permission::RefundsManage),
            'canSeeAmounts' => $user->hasPermission(Permission::AmountsView),
            'canOpenOrder' => $user->hasPermission(Permission::OrdersView),
            'canOpenExpense' => $user->hasPermission(Permission::ExpensesManage),
        ]);
    }

    public function attach(AttachmentRequest $request, StockReturn $return): JsonResponse
    {
        $attachment = $this->attachments->store(
            $return,
            $request->validated('file'),
            AttachmentCategory::Dokumentasi,
            $request->user(),
        );

        return ApiResponse::success('Dokumentasi diunggah.', ['id' => $attachment->id], 201);
    }

    public function data(Request $request): JsonResponse
    {
        Gate::authorize(Permission::ReturnsManage->value);

        $perPage = $this->perPage();

        $query = StockReturn::query()
            ->whereHas('project', fn ($project) => $project->visibleTo($request->user()))
            ->with(['project:id,code,name,status', 'expenseItem:id,name,unit', 'orderItem:id,name,unit', 'refunds'])
            ->withSum(['refunds as realized_total' => fn ($builder) => $builder->where('status', 'terealisasi')], 'amount');

        if ($type = $request->query('type')) {
            $query->where('type', $type);
        }

        if ($projectId = $request->query('project_id')) {
            $query->where('project_id', $projectId);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($search = trim((string) $request->query('search'))) {
            $query->where('code', 'like', "%{$search}%");
        }

        $paginator = $this->sortList($query, ['code', 'return_date', 'qty'])->paginate($perPage);

        $canSeeAmounts = $this->canSeeAmounts($request);

        return $this->listResponse($paginator, fn (StockReturn $return) => $this->hideAmounts($canSeeAmounts, [
            'id' => $return->id,
            'code' => $return->code,
            'type' => $return->type->value,
            'type_label' => $return->type->label(),
            'project' => $return->project?->name,
            'project_id' => $return->project_id,
            'item' => $return->type === ReturnType::Supplier
                ? $return->expenseItem?->name
                : $return->orderItem?->name,
            'qty' => $return->qty,
            'unit_cost' => (float) $return->unit_cost,
            'value' => $return->value(),
            'credit_amount' => (float) $return->credit_amount,
            'realized_total' => round((float) ($return->realized_total ?? 0), 2),
            'resolution' => $return->resolution->value,
            'resolution_label' => $return->resolution->label(),
            'condition' => $return->condition?->value,
            'condition_label' => $return->condition?->label(),
            'is_undelivered' => $return->is_undelivered,
            'status' => $return->status->value,
            'status_label' => $return->status->label(),
            'status_badge' => $return->status->badge(),
            'unit' => $return->expenseItem?->unit ?? $return->orderItem?->unit,
            'return_date' => $return->return_date?->toDateString(),
            'reason' => $return->reason,
            'url' => route('returns.show', $return),
            'can_edit' => $return->status === ReturnStatus::Diproses && ! $return->project->isLocked(),
            'can_close' => $return->status === ReturnStatus::Diproses,
            'pending_refund' => $return->refunds->where('status', 'diproses')->count(),
        ], ['unit_cost', 'value', 'credit_amount', 'realized_total']));
    }

    public function store(ReturnRequest $request): JsonResponse
    {
        $data = $request->validated();

        if ($data['type'] === ReturnType::Supplier->value) {
            $item = ExpenseItem::query()->findOrFail($data['expense_item_id']);
            $this->assertProjectVisible($request, $item->expense->project_id);

            $return = $this->returns->createSupplierReturn($data, $request->user());
        } else {
            $item = OrderItem::query()->findOrFail($data['order_item_id']);
            $this->assertProjectVisible($request, $item->order->project_id);

            $return = $this->returns->createCustomerReturn($data, $request->user());
        }

        return ApiResponse::success('Retur dicatat.', [
            'id' => $return->id,
            'code' => $return->code,
        ], 201);
    }

    public function update(ReturnUpdateRequest $request, StockReturn $return): JsonResponse
    {
        $this->returns->updateReturn($return, $request->validated(), $request->user());

        return ApiResponse::success('Retur diperbarui.');
    }

    public function close(Request $request, StockReturn $return): JsonResponse
    {
        Gate::authorize('manage', $return);

        $shortfall = $return->shortfall();
        $this->returns->close($return, $request->user());

        return ApiResponse::success('Retur ditutup.', $this->hideAmounts($this->canSeeAmounts($request), [
            'shortfall' => $shortfall,
        ], ['shortfall']));
    }

    public function cancel(ReasonRequest $request, StockReturn $return): JsonResponse
    {
        $data = $request->validated();

        $this->returns->cancel($return, $data['reason'], $request->user());

        return ApiResponse::success('Retur dibatalkan.');
    }

    private function assertProjectVisible(Request $request, int $projectId): void
    {
        $visible = Project::query()->visibleTo($request->user())->whereKey($projectId)->exists();

        if (! $visible) {
            throw ValidationException::withMessages(['project' => 'Proyek tidak dapat diakses.']);
        }
    }
}
