<?php

namespace App\Http\Controllers;

use App\Enums\MovementType;
use App\Enums\Permission;
use App\Http\Controllers\Concerns\HidesAmounts;
use App\Http\Controllers\Concerns\PaginatesLists;
use App\Http\Requests\StockAdjustRequest;
use App\Http\Requests\StockAllocateRequest;
use App\Http\Requests\StockManualRequest;
use App\Http\Requests\StockTransferRequest;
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
use App\Services\StockService;
use App\Support\ApiResponse;
use App\Support\Qty;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class InventoryController extends Controller
{
    use HidesAmounts, PaginatesLists;

    public function __construct(private StockService $stock) {}

    public function index(Request $request): View
    {
        Gate::authorize(Permission::StockView->value);

        return view('inventory.index', [
            'projects' => Project::query()->visibleTo($request->user())
                ->whereNull('archived_at')
                ->orderBy('name')
                ->get(['id', 'name', 'code', 'status']),
            'lot' => $request->integer('stock_lot_id') === 0 ? null : StockLot::query()
                ->visibleTo($request->user())
                ->find($request->integer('stock_lot_id')),
            'movementTypes' => MovementType::cases(),
            'canAdjust' => $request->user()->hasPermission(Permission::StockAdjust),
            'canManage' => $request->user()->hasPermission(Permission::StockManage),
            'canSeeAmounts' => $request->user()->hasPermission(Permission::AmountsView),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        Gate::authorize(Permission::StockView->value);

        $perPage = $this->perPage();

        $query = StockLot::query()
            ->visibleTo($request->user())
            ->with(['project:id,code,name,status', 'originProject:id,name']);

        if ($request->query('scope') === 'general') {
            $query->whereNull('project_id');
        } elseif ($request->query('scope') === 'project') {
            $query->whereNotNull('project_id');
        }

        if ($projectId = $request->query('project_id')) {
            $query->where('project_id', $projectId);
        }

        if ($search = trim((string) $request->query('search'))) {
            $query->where(function ($builder) use ($search) {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%");
            });
        }

        if ($category = trim((string) $request->query('category'))) {
            $query->where('category', $category);
        }

        if ($request->query('available') === '1') {
            $query->whereColumn('qty_on_hand', '>', 'qty_reserved');
        }

        $totals = (clone $query)->selectRaw('count(*) as lots, coalesce(sum(qty_on_hand - qty_reserved), 0) as available, coalesce(sum(qty_on_hand * unit_cost), 0) as value')->toBase()->first();
        $summary = $this->hideAmounts($this->canSeeAmounts($request), [
            'lots' => (int) $totals->lots,
            'available' => round((float) $totals->available, 3),
            'value' => round((float) $totals->value, 2),
        ], ['value']);

        // Tanpa pilihan urutan: nama, lalu lot terlama dulu (BR-16).
        $query = $request->filled('sort')
            ? $this->sortList($query, ['name', 'sku', 'category', 'qty_on_hand', 'qty_reserved'])
            : $query->orderBy('name')->orderBy('id');
        $paginator = $query->paginate($perPage);

        $canSeeAmounts = $this->canSeeAmounts($request);
        $canManage = $request->user()->hasPermission(Permission::StockManage);
        $canAdjust = $request->user()->hasPermission(Permission::StockAdjust);

        return $this->listResponse($paginator, fn (StockLot $lot) => $this->hideAmounts($canSeeAmounts, [
            'id' => $lot->id,
            'name' => $lot->name,
            'sku' => $lot->sku,
            'category' => $lot->category,
            'notes' => $lot->notes,
            'unit' => $lot->unit,
            'project' => $lot->project?->name,
            'project_id' => $lot->project_id,
            'origin_project' => $lot->originProject?->name,
            'unit_cost' => (float) $lot->unit_cost,
            'qty_on_hand' => (float) $lot->qty_on_hand,
            'qty_reserved' => (float) $lot->qty_reserved,
            'available' => $lot->available(),
            'can_transfer' => $canManage && $lot->project !== null && ! $lot->project->isLocked() && $lot->available() > 0.0001,
            'can_adjust' => $canAdjust && ! $lot->project?->isLocked(),
            'value' => round((float) $lot->qty_on_hand * (float) $lot->unit_cost, 2),
            'url' => route('inventory.index', ['tab' => 'movements', 'stock_lot_id' => $lot->id]),
        ], ['unit_cost', 'value']), ['summary' => $summary]);
    }

    public function movements(Request $request): JsonResponse
    {
        Gate::authorize(Permission::StockView->value);

        $perPage = $this->perPage();

        $user = $request->user();
        $sources = [
            GoodsReceipt::class => ['expenseItem.expense:id,code'],
            StockAllocation::class => ['orderItem.order:id,code'],
            LossRecord::class => ['project'],
        ];
        $query = StockMovement::query()
            ->with([
                'lot:id,name,unit', 'creator:id,name', 'project:id,name',
                'reference' => fn (MorphTo $reference) => $reference->morphWith($sources),
                'reversalOf.reference' => fn (MorphTo $reference) => $reference->morphWith($sources),
            ])
            ->whereHas('lot', fn ($lot) => $lot->visibleTo($user))
            ->where(fn ($movement) => $movement
                ->whereNull('project_id')
                ->orWhereHas('project', fn ($project) => $project->visibleTo($user)));

        if ($search = trim((string) $request->query('search'))) {
            $query->where(fn ($movement) => $movement
                ->where('notes', 'like', "%{$search}%")
                ->orWhereHas('lot', fn ($lot) => $lot->where('name', 'like', "%{$search}%")));
        }

        if ($from = $request->query('from')) {
            $query->whereDate('occurred_on', '>=', $from);
        }

        if ($to = $request->query('to')) {
            $query->whereDate('occurred_on', '<=', $to);
        }

        if ($lotId = $request->query('stock_lot_id')) {
            $query->where('stock_lot_id', $lotId);
        }

        if ($projectId = $request->query('project_id')) {
            $query->where('project_id', $projectId);
        }

        if ($type = $request->query('type')) {
            $query->where('type', $type);
        }

        $paginator = $query->orderByDesc('occurred_on')->orderByDesc('id')->paginate($perPage);

        $canSeeAmounts = $this->canSeeAmounts($request);

        return $this->listResponse($paginator, fn (StockMovement $movement) => $this->hideAmounts($canSeeAmounts, [
            'id' => $movement->id,
            'date' => $movement->occurred_on?->toDateString(),
            'type' => $movement->type->value,
            'type_label' => $movement->type->label(),
            'lot' => $movement->lot?->name,
            'unit' => $movement->lot?->unit,
            'qty' => $movement->qty,
            'unit_cost' => (float) $movement->unit_cost,
            'value' => round($movement->qty * (float) $movement->unit_cost, 2),
            'project' => $movement->project?->name,
            'reference' => $this->source($movement->reference ?? $movement->reversalOf?->reference, $user),
            'notes' => $movement->notes,
            'user' => $movement->creator?->name,
        ], ['unit_cost', 'value']));
    }

    /**
     * Transaksi sumber mutasi. Tautan hanya diberikan bila pengguna boleh membuka halamannya.
     *
     * @return array{label: string, url: string|null}|null
     */
    private function source(?Model $reference, User $user): ?array
    {
        [$label, $allowed, $url] = match (true) {
            $reference instanceof GoodsReceipt => [
                $reference->expenseItem->expense->code,
                $user->hasPermission(Permission::ExpensesManage),
                fn (): string => route('expenses.show', $reference->expenseItem->expense_id),
            ],
            $reference instanceof StockAllocation => [
                $reference->orderItem->order->code,
                $user->hasPermission(Permission::OrdersView),
                fn (): string => route('orders.show', $reference->orderItem->order_id),
            ],
            $reference instanceof StockReturn => [
                $reference->code,
                $user->hasPermission(Permission::ReturnsManage),
                fn (): string => route('returns.show', $reference),
            ],
            $reference instanceof LossRecord => [
                $reference->code,
                $user->can('view', $reference),
                fn (): string => route('damage-reports.show', $reference),
            ],
            $reference instanceof StockLot => [
                'Lot #'.$reference->id,
                $reference->isVisibleTo($user),
                fn (): string => route('inventory.index', ['tab' => 'movements', 'stock_lot_id' => $reference->id]),
            ],
            default => [null, false, null],
        };

        return $label === null ? null : ['label' => $label, 'url' => $allowed ? $url() : null];
    }

    public function transfer(StockTransferRequest $request): JsonResponse
    {
        $data = $request->validated();

        $lot = StockLot::query()->findOrFail($data['stock_lot_id']);

        $general = $this->stock->transferToGeneral($lot, (float) $data['qty'], $request->user(), $data['reason'] ?? null);

        return ApiResponse::success('Stok dipindahkan ke stok umum.', [
            'lot_id' => $general->id,
            'available' => $general->available(),
        ], 201);
    }

    public function transferAll(Request $request, Project $project): JsonResponse
    {
        Gate::authorize(Permission::StockManage->value);
        abort_unless($project->isVisibleTo($request->user()), 403);

        $qty = $this->stock->transferAllToGeneral($project, $request->user());

        return ApiResponse::success(Qty::format($qty).' unit dipindahkan ke stok umum.', ['qty' => $qty], 201);
    }

    public function manual(StockManualRequest $request): JsonResponse
    {
        $data = $request->validated();

        $lot = $this->stock->manualIn(
            $data['project_id'] ?? null,
            $data['name'],
            $data['unit'],
            (float) $data['qty'],
            (float) ($data['unit_cost'] ?? 0),
            $request->user(),
            $data['notes'] ?? $data['reason'] ?? null,
            $data['sku'] ?? null,
            $data['category'] ?? null,
        );

        return ApiResponse::success('Stok manual ditambahkan.', ['id' => $lot->id], 201);
    }

    public function adjust(StockAdjustRequest $request): JsonResponse
    {
        $data = $request->validated();

        $lot = StockLot::query()->findOrFail($data['stock_lot_id']);

        $loss = $this->stock->adjust($lot, (float) $data['delta'], $data['reason'], $request->user());

        return ApiResponse::success('Stok disesuaikan.', [
            'loss_id' => $loss?->id,
            'available' => $lot->fresh()->available(),
        ]);
    }

    public function allocate(StockAllocateRequest $request): JsonResponse
    {
        $data = $request->validated();

        $return = isset($data['return_id']) ? StockReturn::query()->findOrFail($data['return_id']) : null;

        if ($return !== null && ($return->order_item_id === null || $return->order_item_id !== (int) ($data['order_item_id'] ?? $return->order_item_id))) {
            throw ValidationException::withMessages(['return_id' => 'Retur ini tidak menunggu barang pengganti.']);
        }

        $item = OrderItem::query()->with('order.project')->findOrFail($return?->order_item_id ?? $data['order_item_id']);

        if (! $item->order->project->isVisibleTo($request->user())) {
            throw ValidationException::withMessages(['order_item_id' => 'Pesanan tidak dapat diakses.']);
        }

        $lot = StockLot::query()->findOrFail($data['stock_lot_id']);
        $allocation = $return === null
            ? $this->stock->allocate($item, $lot, (float) $data['qty'], $request->user())
            : $this->stock->issueReplacement($return, $lot, (float) $data['qty'], $request->user());

        return ApiResponse::success($return === null ? 'Stok dialokasikan.' : 'Barang pengganti dikeluarkan.', [
            'id' => $allocation->id,
            'available' => $lot->fresh()->available(),
        ], 201);
    }

    public function release(Request $request, StockAllocation $allocation): JsonResponse
    {
        Gate::authorize(Permission::StockManage->value);
        Gate::authorize('view', $allocation->orderItem->order->project);

        if ($allocation->return_id === null) {
            $this->stock->release($allocation);
        } else {
            $this->stock->cancelReplacement($allocation, $request->user());
        }

        return ApiResponse::success('Alokasi dilepas.');
    }

    public function orderItems(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('view', $order);

        $order->load('items.allocations.lot');
        $canSeeAmounts = $this->canSeeAmounts($request);

        return ApiResponse::success('Item pesanan dimuat.', [
            'items' => $order->items->map(fn (OrderItem $item) => [
                'id' => $item->id,
                'name' => $item->name,
                'unit' => $item->unit,
                'qty' => $item->qty,
                'tracks_stock' => $item->tracks_stock,
                'allocated' => $item->allocatedQty(),
                'checked' => $item->isChecked(),
            ])->all(),
            'lots' => $request->user()->cannot(Permission::StockView->value) ? [] : StockLot::query()
                ->where(fn ($builder) => $builder->whereNull('project_id')->orWhere('project_id', $order->project_id))
                ->whereColumn('qty_on_hand', '>', 'qty_reserved')
                ->orderBy('id')
                ->get(['id', 'name', 'unit', 'unit_cost', 'qty_on_hand', 'qty_reserved', 'project_id'])
                ->map(fn (StockLot $lot) => $this->hideAmounts($canSeeAmounts, [
                    'id' => $lot->id,
                    'name' => $lot->name,
                    'unit' => $lot->unit,
                    'unit_cost' => (float) $lot->unit_cost,
                    'available' => $lot->available(),
                    'project_id' => $lot->project_id,
                ], ['unit_cost']))->all(),
        ]);
    }
}
