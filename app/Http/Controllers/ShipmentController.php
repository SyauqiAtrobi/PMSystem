<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Enums\RoleName;
use App\Http\Controllers\Concerns\HidesAmounts;
use App\Http\Controllers\Concerns\PaginatesLists;
use App\Http\Requests\GoodsReceiptRequest;
use App\Http\Requests\ReasonRequest;
use App\Http\Requests\ShipmentBulkReceiveRequest;
use App\Models\ExpenseItem;
use App\Models\GoodsReceipt;
use App\Models\Project;
use App\Models\StockReturn;
use App\Services\StockService;
use App\Support\ApiResponse;
use App\Support\Qty;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ShipmentController extends Controller
{
    use HidesAmounts, PaginatesLists;

    public function __construct(private StockService $stock) {}

    public function index(Request $request): View
    {
        Gate::authorize(Permission::ReceiptsRecord->value);

        return view('shipments.index', [
            'projects' => Project::query()->visibleTo($request->user())
                ->whereNull('archived_at')
                ->orderBy('name')
                ->get(['id', 'name', 'code']),
            'canSeeAmounts' => $request->user()->hasPermission(Permission::AmountsView),
            'canReturn' => $request->user()->hasPermission(Permission::ReturnsManage),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        Gate::authorize(Permission::ReceiptsRecord->value);

        $perPage = $this->perPage();
        $user = $request->user();

        $query = ExpenseItem::query()
            ->with(['project:id,name,code,status', 'expense:id,code,project_id,category,voided_at', 'expense.project:id,name,code,status', 'lot:id,expense_item_id,qty_on_hand,qty_reserved'])
            ->withSum(['receipts as received_total' => fn ($builder) => $builder->whereNull('voided_at')->whereNull('return_id')], 'qty')
            ->withSum('undeliveredReturns as undelivered_total', 'qty');

        if ($user->hasRole(RoleName::Staff)) {
            $query->where(function (Builder $builder) use ($user) {
                $builder->whereHas('project', fn ($project) => $project->visibleTo($user))
                    ->orWhereHas('expense.project', fn ($project) => $project->visibleTo($user));
            });
        }

        if ($search = trim((string) $request->query('search'))) {
            $query->where(function ($builder) use ($search) {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhereHas('expense', fn ($expense) => $expense->where('code', 'like', "%{$search}%"));
            });
        }

        if ($projectId = $request->query('project_id')) {
            $query->where(function (Builder $builder) use ($projectId) {
                $builder->where('project_id', $projectId)
                    ->orWhereHas('expense', fn ($expense) => $expense->where('project_id', $projectId));
            });
        }

        if ($request->query('pending') === '1') {
            $query->awaitingDelivery();
        }

        $summary = [
            'total' => (clone $query)->count(),
            'waiting' => (clone $query)->awaitingDelivery()->count(),
        ];

        $paginator = $this->sortList($query, ['name', 'qty'])->paginate($perPage);

        $canSeeAmounts = $this->canSeeAmounts($request);
        $canOpenExpense = $request->user()->hasPermission(Permission::ExpensesManage);
        $canReturn = $request->user()->hasPermission(Permission::ReturnsManage);

        return $this->listResponse($paginator, function (ExpenseItem $item) use ($canSeeAmounts, $canOpenExpense, $canReturn) {
            $received = round((float) ($item->received_total ?? 0), 3);
            $undelivered = round((float) ($item->undelivered_total ?? 0), 3);
            $remaining = max(0.0, round((float) $item->qty - $received - $undelivered, 3));
            $voided = $item->expense->isVoided();
            $project = $item->resolvedProject();
            $locked = $project !== null && $project->isLocked();
            [$statusLabel, $statusBadge] = match (true) {
                $voided => ['Dibatalkan', 'danger'],
                $remaining > 0.0001 => $received > 0.0001 ? ['Sebagian', 'warning'] : ['Belum datang', 'neutral'],
                $received <= 0.0001 => ['Tidak dikirim', 'danger'],
                default => ['Lengkap', 'success'],
            };

            return $this->hideAmounts($canSeeAmounts, [
                'id' => $item->id,
                'name' => $item->name,
                'unit' => $item->unit,
                'qty' => (float) $item->qty,
                'received' => $received,
                'undelivered' => $undelivered,
                'remaining' => $remaining,
                'available_stock' => $item->lot ? $item->lot->available() : 0.0,
                'status_label' => $statusLabel,
                'status_badge' => $statusBadge,
                'unit_price' => (float) $item->unit_price,
                'expense' => $item->expense->code,
                'expense_id' => $item->expense_id,
                'expense_url' => $canOpenExpense ? route('expenses.show', $item->expense_id) : null,
                'project' => $project?->name ?? ($item->expense->category?->label() ?? 'Stok Umum'),
                'project_id' => $project?->id,
                'voided' => $voided,
                'locked' => $locked,
                'can_return' => $canReturn && ! $voided && ! $locked && ($remaining > 0.0001 || ($item->lot !== null && $item->lot->available() > 0.0001)),
            ], ['unit_price']);
        }, ['summary' => $summary]);
    }

    public function history(Request $request, ExpenseItem $item): JsonResponse
    {
        Gate::authorize(Permission::ReceiptsRecord->value);
        $project = $item->resolvedProject();
        if ($project !== null) {
            Gate::authorize('view', $project);
        }

        $receipts = $item->receipts()
            ->with('receivedBy:id,name')
            ->orderByDesc('received_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (GoodsReceipt $receipt) => [
                'id' => $receipt->id,
                'qty' => (float) $receipt->qty,
                'received_date' => $receipt->received_date?->toDateString(),
                'notes' => $receipt->notes,
                'replacement' => $receipt->return_id !== null,
                'voided' => $receipt->isVoided(),
                'void_reason' => $receipt->void_reason,
                'received_by' => $receipt->receivedBy?->name,
            ])
            ->all();

        return ApiResponse::success('Riwayat penerimaan dimuat.', ['items' => $receipts]);
    }

    public function store(GoodsReceiptRequest $request): JsonResponse
    {
        $data = $request->validated();

        $item = ExpenseItem::query()->with(['project', 'expense'])->findOrFail($data['expense_item_id']);

        if ($item->expense->isVoided()) {
            return ApiResponse::error('Pengeluaran sudah dibatalkan.', 422, ['expense' => 'Pengeluaran sudah dibatalkan.']);
        }

        $receipt = $this->stock->receive(
            $item,
            (float) $data['qty'],
            $data['received_date'],
            $request->user(),
            isset($data['return_id']) ? StockReturn::query()->findOrFail($data['return_id']) : null,
            $data['notes'] ?? null,
        );

        $lot = $item->fresh()->lot;
        $message = $lot === null ? 'Penerimaan dicatat.' : sprintf(
            'Penerimaan dicatat. Stok dari pembelian ini: %s teralokasi, %s tersedia.',
            Qty::format($lot->qty_reserved),
            Qty::format($lot->available()),
        );

        return ApiResponse::success($message, [
            'id' => $receipt->id,
            'qty' => (float) $receipt->qty,
            'allocated' => $lot !== null ? (float) $lot->qty_reserved : 0.0,
            'available' => $lot?->available() ?? 0.0,
        ], 201);
    }

    public function update(GoodsReceiptRequest $request, GoodsReceipt $receipt): JsonResponse
    {
        $data = $request->validated();

        $receipt = $this->stock->updateReceipt(
            $receipt,
            (float) $data['qty'],
            $data['received_date'],
            $data['notes'] ?? null,
            $request->user(),
        );

        return ApiResponse::success('Penerimaan diperbarui.', [
            'id' => $receipt->id,
            'qty' => (float) $receipt->qty,
        ]);
    }

    public function bulkReceive(ShipmentBulkReceiveRequest $request): JsonResponse
    {
        $data = $request->validated();

        $date = $data['received_date'] ?? now()->toDateString();
        $items = ExpenseItem::query()->with(['project', 'expense.project'])->whereIn('id', $data['ids'])->get();
        $processed = 0;

        foreach ($items as $item) {
            $project = $item->resolvedProject();

            if ($project !== null && (! $project->isVisibleTo($request->user()) || $project->isLocked())) {
                continue;
            }

            if ($item->expense->isVoided()) {
                continue;
            }

            $remaining = $item->remainingQty();

            if ($remaining > 0.0001) {
                $this->stock->receive($item, $remaining, $date, $request->user(), null, 'Penerimaan massal');
                $processed++;
            }
        }

        return ApiResponse::success("{$processed} barang berhasil ditandai diterima.", ['processed' => $processed]);
    }

    public function void(ReasonRequest $request, GoodsReceipt $receipt): JsonResponse
    {
        $data = $request->validated();

        $this->stock->reverseReceipt($receipt, $request->user(), $data['reason']);

        return ApiResponse::success('Penerimaan dibatalkan.');
    }
}
