<?php

namespace App\Http\Controllers;

use App\Enums\AttachmentCategory;
use App\Enums\Permission;
use App\Http\Controllers\Concerns\HidesAmounts;
use App\Http\Controllers\Concerns\PaginatesLists;
use App\Http\Requests\AttachmentRequest;
use App\Http\Requests\ExpenseRequest;
use App\Http\Requests\ReasonRequest;
use App\Models\Attachment;
use App\Models\Expense;
use App\Models\ExpenseItem;
use App\Models\OrderItem;
use App\Models\Project;
use App\Services\AttachmentService;
use App\Services\PurchaseService;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ExpenseController extends Controller
{
    use HidesAmounts, PaginatesLists;

    public function __construct(
        private PurchaseService $purchases,
        private AttachmentService $attachments,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize(Permission::ExpensesManage->value);

        return view('expenses.index', [
            'projects' => Project::query()->visibleTo($request->user())
                ->whereNull('archived_at')
                ->orderBy('name')
                ->get(['id', 'name', 'code']),
            'canSeeAmounts' => $this->canSeeAmounts($request),
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize(Permission::ExpensesManage->value);
        Gate::authorize(Permission::AmountsView->value);

        return view('expenses.show', [
            'expense' => null,
            'projects' => Project::query()->visibleTo($request->user())->whereNull('archived_at')->orderBy('name')->get()
                ->reject(fn (Project $project) => $project->isLocked()),
            'selectedProject' => $request->integer('project_id') ?: null,
            'canSeeAmounts' => true,
            'canEdit' => true,
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        Gate::authorize(Permission::ExpensesManage->value);

        $perPage = $this->perPage();

        $canSeeAmounts = $this->canSeeAmounts($request);

        $query = Expense::query()
            ->whereHas('project', fn ($project) => $project->visibleTo($request->user()));

        if ($search = trim((string) $request->query('search'))) {
            $query->where(function ($builder) use ($search) {
                $builder->where('code', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($projectId = $request->query('project_id')) {
            $query->where('project_id', $projectId);
        }

        if ($from = $request->query('from')) {
            $query->whereDate('expense_date', '>=', $from);
        }

        if ($to = $request->query('to')) {
            $query->whereDate('expense_date', '<=', $to);
        }

        if ($request->query('voided') === '1') {
            $query->whereNotNull('voided_at');
        } elseif ($request->query('voided') !== 'all') {
            $query->whereNull('voided_at');
        }

        $summary = $canSeeAmounts ? ['summary' => $this->summary($query)] : [];

        $query->with(['project:id,code,name,status'])
            ->withSum('items as items_total', DB::raw('qty * unit_price'))
            ->withCount('items');

        $paginator = $this->sortList(
            $query,
            ['code', 'expense_date', ...($canSeeAmounts ? ['amount'] : [])],
            'expense_date',
        )->paginate($perPage);

        $user = $request->user();

        return $this->listResponse($paginator, function (Expense $expense) use ($canSeeAmounts, $user) {
            $itemsTotal = (float) ($expense->items_total ?? 0);

            return $this->hideAmounts($canSeeAmounts, [
                'id' => $expense->id,
                'url' => route('expenses.show', $expense),
                'can_edit' => $canSeeAmounts && ! $expense->isVoided() && ! $expense->project->isLocked() && $user->can('update', $expense),
                'code' => $expense->code,
                'project' => $expense->project?->name,
                'project_id' => $expense->project_id,
                'expense_date' => $expense->expense_date?->toDateString(),
                'amount' => (float) $expense->amount,
                'items_total' => round($itemsTotal, 2),
                'direct_cost' => round((float) $expense->amount - $itemsTotal, 2),
                'items_count' => (int) $expense->items_count,
                'description' => $expense->description,
                'voided' => $expense->isVoided(),
                'void_reason' => $expense->void_reason,
            ], ['amount', 'items_total', 'direct_cost']);
        }, $summary);
    }

    /**
     * Total seluruh hasil filter, bukan hanya halaman ini. Pengeluaran yang dibatalkan tidak dihitung (AC-EXPENSE-006).
     *
     * @param  Builder<Expense>  $query
     * @return array{amount: float, items_total: float, direct_cost: float}
     */
    private function summary(Builder $query): array
    {
        $active = (clone $query)->whereNull('voided_at');
        $amount = (float) (clone $active)->sum('amount');
        $itemsTotal = (float) ExpenseItem::query()
            ->whereIn('expense_id', $active->select('id'))
            ->sum(DB::raw('qty * unit_price'));

        return [
            'amount' => round($amount, 2),
            'items_total' => round($itemsTotal, 2),
            'direct_cost' => round($amount - $itemsTotal, 2),
        ];
    }

    public function show(Request $request, Expense $expense): View
    {
        Gate::authorize('view', $expense);

        $expense->load(['project', 'items.orderItem.order:id,code', 'items.lot']);
        $canManage = $request->user()->can('update', $expense) && ! $expense->project->isLocked();

        return view('expenses.show', [
            'expense' => $expense,
            'attachments' => Attachment::query()
                ->where('attachable_type', Expense::class)
                ->where('attachable_id', $expense->id)
                ->with('uploader:id,name')
                ->get()
                ->filter(fn (Attachment $attachment) => $request->user()->can('view', $attachment)),
            'canSeeAmounts' => $this->canSeeAmounts($request),
            'canManage' => $canManage,
            'canEdit' => $canManage && $this->canSeeAmounts($request),
        ]);
    }

    public function store(ExpenseRequest $request): JsonResponse
    {
        $data = $request->validated();
        $project = Project::query()->findOrFail($data['project_id']);

        $expense = $this->purchases->create($project, $data, $request->user());

        return ApiResponse::success('Pengeluaran disimpan.', $this->hideAmounts($this->canSeeAmounts($request), [
            'id' => $expense->id,
            'url' => route('expenses.show', $expense),
            'code' => $expense->code,
            'direct_cost' => $expense->directCost(),
        ], ['direct_cost']), 201);
    }

    public function update(ExpenseRequest $request, Expense $expense): JsonResponse
    {
        $data = $request->validated();

        $this->purchases->update($expense, $data, $request->user());

        return ApiResponse::success('Pengeluaran diperbarui.');
    }

    public function void(ReasonRequest $request, Expense $expense): JsonResponse
    {
        $data = $request->validated();

        $this->purchases->void($expense, $data['reason'], $request->user());

        return ApiResponse::success('Pengeluaran dibatalkan.');
    }

    public function attach(AttachmentRequest $request, Expense $expense): JsonResponse
    {
        $data = $request->validated();

        $attachment = $this->attachments->store(
            $expense,
            $data['file'],
            AttachmentCategory::Nota,
            $request->user(),
        );

        return ApiResponse::success('Nota diunggah.', ['id' => $attachment->id], 201);
    }

    public function suggestion(OrderItem $item): JsonResponse
    {
        Gate::authorize(Permission::ExpensesManage->value);
        Gate::authorize('view', $item->order->project);

        return ApiResponse::success('Saran pembelian dimuat.', $this->purchases->suggestion($item));
    }

    public function orderItems(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        $items = OrderItem::query()
            ->whereHas('order', fn ($builder) => $builder->where('project_id', $project->id)->whereNull('cancelled_at'))
            ->with('order:id,code')
            ->orderBy('name')
            ->get()
            ->map(fn (OrderItem $item) => [
                'id' => $item->id,
                'name' => $item->name,
                'unit' => $item->unit,
                'qty' => $item->qty,
                'order' => $item->order?->code,
            ])
            ->all();

        return ApiResponse::success('Item pesanan dimuat.', ['items' => $items]);
    }
}
