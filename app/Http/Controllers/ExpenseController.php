<?php

namespace App\Http\Controllers;

use App\Enums\AttachmentCategory;
use App\Enums\ExpenseCategory;
use App\Enums\Permission;
use App\Enums\RoleName;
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
            'categories' => ExpenseCategory::cases(),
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
            'categories' => ExpenseCategory::cases(),
            'selectedProject' => $request->integer('project_id') ?: null,
            'canSeeAmounts' => true,
            'canEdit' => true,
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        Gate::authorize(Permission::ExpensesManage->value);

        $perPage = $this->perPage();
        $user = $request->user();
        $canSeeAmounts = $this->canSeeAmounts($request);

        $query = Expense::query();

        if ($user->hasRole(RoleName::Staff)) {
            $query->where(function (Builder $builder) use ($user) {
                $builder->whereHas('project', fn ($project) => $project->visibleTo($user))
                    ->orWhereHas('items.project', fn ($project) => $project->visibleTo($user));
            });
        }

        if ($search = trim((string) $request->query('search'))) {
            $numeric = preg_replace('/[^\d]/', '', $search);

            $query->where(function (Builder $builder) use ($search, $numeric, $canSeeAmounts) {
                $builder->where('code', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhereHas('items', fn ($items) => $items->where('name', 'like', "%{$search}%"));

                if ($canSeeAmounts && $numeric !== '' && strlen($numeric) >= 2) {
                    $builder->orWhereRaw('CAST(amount AS CHAR) LIKE ?', ["%{$numeric}%"])
                        ->orWhereRaw('CAST(FLOOR(amount) AS CHAR) LIKE ?', ["%{$numeric}%"]);
                }
            });
        }

        if ($projectId = $request->query('project_id')) {
            if ($projectId === 'general') {
                $query->whereNull('project_id');
            } else {
                $query->where(function (Builder $builder) use ($projectId) {
                    $builder->where('project_id', $projectId)
                        ->orWhereHas('items', fn ($items) => $items->where('project_id', $projectId));
                });
            }
        }

        if ($category = $request->query('category')) {
            $query->where('category', $category);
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

        $query->with(['project:id,code,name,status', 'items:id,expense_id,project_id,name,qty,unit', 'items.project:id,code,name'])
            ->withSum('items as items_total', DB::raw('qty * unit_price'))
            ->withCount('items');

        $paginator = $this->sortList(
            $query,
            ['code', 'expense_date', ...($canSeeAmounts ? ['amount'] : [])],
            'expense_date',
        )->paginate($perPage);

        return $this->listResponse($paginator, function (Expense $expense) use ($canSeeAmounts, $user) {
            $itemsTotal = (float) ($expense->items_total ?? 0);
            $category = $expense->category ?? ExpenseCategory::Proyek;

            $projectNames = collect();
            if ($expense->project !== null) {
                $projectNames->push($expense->project->name);
            }
            foreach ($expense->items as $item) {
                if ($item->project !== null) {
                    $projectNames->push($item->project->name);
                }
            }
            $uniqueProjects = $projectNames->unique()->values();
            $projectLabel = $uniqueProjects->isNotEmpty()
                ? $uniqueProjects->implode(', ')
                : $category->label();

            $itemNames = $expense->items->pluck('name')->filter()->values();
            $itemsSummary = $itemNames->isEmpty()
                ? null
                : ($itemNames->count() <= 2
                    ? $itemNames->implode(', ')
                    : $itemNames->take(2)->implode(', ').' +'.($itemNames->count() - 2).' lainnya');

            return $this->hideAmounts($canSeeAmounts, [
                'id' => $expense->id,
                'url' => route('expenses.show', $expense),
                'can_edit' => $canSeeAmounts && ! $expense->isVoided() && ! $expense->isProjectLocked() && $user->can('update', $expense),
                'code' => $expense->code,
                'category' => $category->value,
                'category_label' => $category->label(),
                'category_badge' => $category->badge(),
                'project' => $projectLabel,
                'project_id' => $expense->project_id,
                'expense_date' => $expense->expense_date?->toDateString(),
                'amount' => (float) $expense->amount,
                'shipping_cost' => (float) ($expense->shipping_cost ?? 0),
                'discount_amount' => (float) ($expense->discount_amount ?? 0),
                'dp_percentage' => $expense->dp_percentage !== null ? (float) $expense->dp_percentage : null,
                'dp_amount' => $expense->dp_amount !== null ? (float) $expense->dp_amount : null,
                'items_total' => round($itemsTotal, 2),
                'direct_cost' => round((float) $expense->amount - $itemsTotal, 2),
                'items_count' => (int) $expense->items_count,
                'items_summary' => $itemsSummary,
                'description' => $expense->description,
                'voided' => $expense->isVoided(),
                'void_reason' => $expense->void_reason,
            ], ['amount', 'shipping_cost', 'discount_amount', 'dp_percentage', 'dp_amount', 'items_total', 'direct_cost']);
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

        $expense->load(['project', 'items.project:id,code,name', 'items.orderItem.order:id,code', 'items.lot']);
        $canManage = $request->user()->can('update', $expense) && ! $expense->isProjectLocked();

        return view('expenses.show', [
            'expense' => $expense,
            'projects' => Project::query()->visibleTo($request->user())->whereNull('archived_at')->orderBy('name')->get()
                ->reject(fn (Project $project) => $project->isLocked()),
            'categories' => ExpenseCategory::cases(),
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
        $project = ! empty($data['project_id']) ? Project::query()->findOrFail($data['project_id']) : null;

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
        $files = $request->hasFile('files')
            ? $request->file('files')
            : [$data['file']];

        $ids = [];
        foreach ($files as $file) {
            $attachment = $this->attachments->store($expense, $file, AttachmentCategory::Nota, $request->user());
            $ids[] = $attachment->id;
        }

        return ApiResponse::success('Nota diunggah.', ['id' => $ids[0] ?? null, 'ids' => $ids], 201);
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
                'qty' => (float) $item->qty,
                'order' => $item->order?->code,
            ])
            ->all();

        return ApiResponse::success('Item pesanan dimuat.', ['items' => $items]);
    }
}
