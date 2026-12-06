<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Http\Controllers\Concerns\HidesAmounts;
use App\Http\Controllers\Concerns\PaginatesLists;
use App\Http\Requests\GoodsReceiptRequest;
use App\Http\Requests\ReasonRequest;
use App\Models\ExpenseItem;
use App\Models\GoodsReceipt;
use App\Models\Project;
use App\Models\StockReturn;
use App\Services\StockService;
use App\Support\ApiResponse;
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
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        Gate::authorize(Permission::ReceiptsRecord->value);

        $perPage = $this->perPage();

        $query = ExpenseItem::query()
            ->with(['expense:id,code,project_id,voided_at', 'expense.project:id,name,code,status'])
            ->withSum(['receipts as received_total' => fn ($builder) => $builder->whereNull('voided_at')->whereNull('return_id')], 'qty')
            ->withSum('undeliveredReturns as undelivered_total', 'qty')
            ->whereHas('expense.project', fn ($project) => $project->visibleTo($request->user()));

        if ($search = trim((string) $request->query('search'))) {
            $query->where(function ($builder) use ($search) {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhereHas('expense', fn ($expense) => $expense->where('code', 'like', "%{$search}%"));
            });
        }

        if ($projectId = $request->query('project_id')) {
            $query->whereHas('expense', fn ($expense) => $expense->where('project_id', $projectId));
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

        return $this->listResponse($paginator, function (ExpenseItem $item) use ($canSeeAmounts, $canOpenExpense) {
            $received = (int) ($item->received_total ?? 0);
            $undelivered = (int) ($item->undelivered_total ?? 0);
            $remaining = max(0, $item->qty - $received - $undelivered);
            $voided = $item->expense->isVoided();
            [$statusLabel, $statusBadge] = match (true) {
                $voided => ['Dibatalkan', 'danger'],
                $remaining > 0 => $received > 0 ? ['Sebagian', 'warning'] : ['Belum datang', 'neutral'],
                $received === 0 => ['Tidak dikirim', 'danger'],
                default => ['Lengkap', 'success'],
            };

            return $this->hideAmounts($canSeeAmounts, [
                'id' => $item->id,
                'name' => $item->name,
                'unit' => $item->unit,
                'qty' => $item->qty,
                'received' => $received,
                'undelivered' => $undelivered,
                'remaining' => $remaining,
                'status_label' => $statusLabel,
                'status_badge' => $statusBadge,
                'unit_price' => (float) $item->unit_price,
                'expense' => $item->expense->code,
                'expense_id' => $item->expense_id,
                'expense_url' => $canOpenExpense ? route('expenses.show', $item->expense_id) : null,
                'project' => $item->expense->project->name,
                'project_id' => $item->expense->project_id,
                'voided' => $voided,
                'locked' => $item->expense->project->isLocked(),
            ], ['unit_price']);
        }, ['summary' => $summary]);
    }

    public function history(Request $request, ExpenseItem $item): JsonResponse
    {
        Gate::authorize(Permission::ReceiptsRecord->value);
        Gate::authorize('view', $item->expense->project);

        $receipts = $item->receipts()
            ->with('receivedBy:id,name')
            ->orderByDesc('received_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (GoodsReceipt $receipt) => [
                'id' => $receipt->id,
                'qty' => $receipt->qty,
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

        $item = ExpenseItem::query()->with('expense')->findOrFail($data['expense_item_id']);

        if ($item->expense->isVoided()) {
            return ApiResponse::error('Pengeluaran sudah dibatalkan.', 422, ['expense' => 'Pengeluaran sudah dibatalkan.']);
        }

        $receipt = $this->stock->receive(
            $item,
            (int) $data['qty'],
            $data['received_date'],
            $request->user(),
            isset($data['return_id']) ? StockReturn::query()->findOrFail($data['return_id']) : null,
            $data['notes'] ?? null,
        );

        $lot = $item->fresh()->lot;
        $message = $lot === null ? 'Penerimaan dicatat.' : sprintf(
            'Penerimaan dicatat. Stok dari pembelian ini: %d teralokasi, %d tersedia.',
            $lot->qty_reserved,
            $lot->available(),
        );

        return ApiResponse::success($message, [
            'id' => $receipt->id,
            'qty' => $receipt->qty,
            'allocated' => $lot !== null ? (int) $lot->qty_reserved : 0,
            'available' => $lot?->available() ?? 0,
        ], 201);
    }

    public function void(ReasonRequest $request, GoodsReceipt $receipt): JsonResponse
    {
        $data = $request->validated();

        $this->stock->reverseReceipt($receipt, $request->user(), $data['reason']);

        return ApiResponse::success('Penerimaan dibatalkan.');
    }
}
