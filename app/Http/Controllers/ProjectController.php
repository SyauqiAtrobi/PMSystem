<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Enums\ProjectStatus;
use App\Http\Controllers\Concerns\PaginatesLists;
use App\Http\Requests\ProjectBulkRequest;
use App\Http\Requests\ProjectRequest;
use App\Http\Requests\ReasonRequest;
use App\Models\ActivityLog;
use App\Models\LossRecord;
use App\Models\OrderItem;
use App\Models\Project;
use App\Models\StockLot;
use App\Models\User;
use App\Services\DocumentNumberService;
use App\Services\ProjectService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ProjectController extends Controller
{
    use PaginatesLists;

    public function __construct(
        private DocumentNumberService $numbers,
        private ProjectService $projects,
    ) {}

    public function index(): View
    {
        Gate::authorize(Permission::ProjectsView->value);

        return view('projects.index', [
            'statuses' => ProjectStatus::cases(),
            'editableStatuses' => ProjectStatus::selectable(),
            'canManage' => Gate::allows(Permission::ProjectsManage->value),
            'users' => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        Gate::authorize(Permission::ProjectsView->value);

        $perPage = $this->perPage();

        $query = Project::query()
            ->visibleTo($request->user())
            ->with([
                'pic:id,name',
                'orders' => fn ($q) => $q->whereNull('cancelled_at')->select('id', 'project_id', 'status'),
            ])
            ->withCount(['orders as orders_count' => fn ($builder) => $builder->whereNull('cancelled_at')])
            ->addSelect([
                'items_total' => OrderItem::query()
                    ->selectRaw('COUNT(*)')
                    ->join('orders', 'orders.id', '=', 'order_items.order_id')
                    ->whereColumn('orders.project_id', 'projects.id')
                    ->whereNull('orders.cancelled_at'),
                'items_checked' => OrderItem::query()
                    ->selectRaw('COUNT(*)')
                    ->join('orders', 'orders.id', '=', 'order_items.order_id')
                    ->whereColumn('orders.project_id', 'projects.id')
                    ->whereNull('orders.cancelled_at')
                    ->whereNotNull('order_items.checked_at'),
            ]);

        if ($search = trim((string) $request->query('search'))) {
            $query->where(function ($builder) use ($search) {
                $builder->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            });
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($request->query('archived') === '1') {
            $query->whereNotNull('archived_at');
        } elseif ($request->query('archived') !== 'all') {
            $query->whereNull('archived_at');
        }

        $paginator = $query->orderByDesc('id')->paginate($perPage);

        $user = $request->user();

        return $this->listResponse($paginator, function (Project $project) use ($user) {
            $total = (int) ($project->items_total ?? 0);
            $checked = (int) ($project->items_checked ?? 0);
            $stageScore = [
                'order_baru' => 10,
                'design_approve' => 35,
                'siap_produksi' => 60,
                'siap_kirim' => 85,
                'selesai' => 100,
                'retur' => 90,
            ];
            $orderProgress = $project->orders->isNotEmpty()
                ? (int) round($project->orders->avg(fn ($o) => $stageScore[$o->status->value] ?? 0))
                : 0;
            $checkProgress = $total > 0 ? (int) round($checked / $total * 100) : 0;
            $progress = $project->status === ProjectStatus::Selesai ? 100 : max($checkProgress, $orderProgress);

            $orderSummary = $project->orders
                ->groupBy(fn ($o) => $o->status->label())
                ->map(fn ($group, $label) => "{$group->count()} {$label}")
                ->values()
                ->all();

            return [
                'id' => $project->id,
                'code' => $project->code,
                'name' => $project->name,
                'pic' => $project->pic?->name,
                'start_date' => $project->start_date?->toDateString(),
                'target_date' => $project->target_date?->toDateString(),
                'status' => $project->status->value,
                'status_label' => $project->status->label(),
                'status_badge' => $project->status->badge(),
                'order_summary' => $orderSummary,
                'progress' => $progress,
                'orders_count' => (int) $project->orders_count,
                'overdue' => $project->target_date !== null
                    && $project->target_date->isPast()
                    && ! $project->isLocked(),
                'archived' => $project->archived_at !== null,
                'locked' => $project->isLocked(),
                'can_update' => $user->can('update', $project),
                'can_archive' => $user->can('archive', $project),
                'can_delete' => $user->can('delete', $project),
            ];
        }, ['counts' => $this->chipCounts($request)]);
    }

    /**
     * Angka pada chip filter: status mengikuti pilihan arsip, arsip dihitung dari seluruh proyek yang terlihat.
     *
     * @return array{status: array<string, int>, archived: array<string, int>}
     */
    private function chipCounts(Request $request): array
    {
        $visible = fn () => Project::query()->visibleTo($request->user());

        $statusScope = $visible();

        if ($request->query('archived') === '1') {
            $statusScope->whereNotNull('archived_at');
        } elseif ($request->query('archived') !== 'all') {
            $statusScope->whereNull('archived_at');
        }

        return [
            'status' => $statusScope->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($total) => (int) $total)->all(),
            'archived' => [
                '' => $visible()->whereNull('archived_at')->count(),
                '1' => $visible()->whereNotNull('archived_at')->count(),
            ],
        ];
    }

    public function editData(Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        return ApiResponse::success('Data proyek dimuat.', [
            'id' => $project->id,
            'name' => $project->name,
            'description' => $project->description,
            'pic_id' => $project->pic_id,
            'start_date' => $project->start_date?->toDateString(),
            'target_date' => $project->target_date?->toDateString(),
            'status' => $project->status->value,
            'notes' => $project->notes,
            'members' => $project->members()->pluck('users.id')->all(),
        ]);
    }

    public function show(Request $request, Project $project): View
    {
        Gate::authorize('view', $project);

        $project->load(['pic:id,name', 'members:id,name', 'creator:id,name']);

        $counts = [
            'orders' => $project->orders()->whereNull('cancelled_at')->count(),
            'expenses' => $project->expenses()->whereNull('voided_at')->count(),
            'complaints' => $project->complaints()->count(),
            'open_complaints' => $project->complaints()->where('status', '!=', 'selesai')->count(),
            'returns' => $project->returns()->count(),
        ];

        return view('projects.show', [
            'project' => $project,
            'counts' => $counts,
            'canManage' => $request->user()->can('update', $project),
            'canClose' => $request->user()->can('complete', $project) && ! $project->isLocked(),
            'canReopen' => $request->user()->can('reopen', $project) && $project->isLocked(),
            'barriers' => $project->isLocked() ? [] : $this->projects->barriers($project),
            'cancelReason' => $project->status !== ProjectStatus::Dibatalkan ? null : ActivityLog::query()
                ->where('event', 'project.cancelled')
                ->where('project_id', $project->id)
                ->latest('id')
                ->first()?->getAttribute('changes')['reason'] ?? null,
            'canComplaints' => $request->user()->hasPermission(Permission::ComplaintsManage) && ! $project->isLocked(),
            'complaintOrders' => $request->user()->hasPermission(Permission::ComplaintsManage)
                ? $project->orders()->orderByDesc('id')->pluck('code', 'id')
                : collect(),
            'canSeeAmounts' => $request->user()->hasPermission(Permission::AmountsView),
            'canOrders' => $request->user()->hasPermission(Permission::OrdersView),
            'canCreateOrder' => $request->user()->hasPermission(Permission::OrdersManage)
                && $request->user()->hasPermission(Permission::AmountsView)
                && ! $project->isLocked(),
            'canReceipts' => $request->user()->hasPermission(Permission::ReceiptsRecord),
            'canExpenses' => $request->user()->hasPermission(Permission::ExpensesManage),
            'canStock' => $request->user()->hasPermission(Permission::StockView),
            'canStockManage' => $request->user()->hasPermission(Permission::StockManage) && ! $project->isLocked(),
            'canStockAdjust' => $request->user()->hasPermission(Permission::StockAdjust) && ! $project->isLocked(),
            'canProfit' => $request->user()->hasPermission(Permission::ReportsProfit)
                && $request->user()->hasPermission(Permission::AmountsView),
            'canFinance' => $request->user()->hasPermission(Permission::FinanceView),
            'canLosses' => $request->user()->can('viewAny', LossRecord::class),
            'canManageLosses' => $request->user()->hasPermission(Permission::LossesManage),
            'damageLots' => $project->isLocked() ? collect() : StockLot::reportableBy($request->user(), $project)->get(),
            'canReturns' => $request->user()->hasPermission(Permission::ReturnsManage),
            'canRefunds' => $request->user()->hasPermission(Permission::RefundsManage),
            'canTasks' => $request->user()->hasPermission(Permission::TasksUpdateOwn),
            'users' => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(ProjectRequest $request): JsonResponse
    {
        $data = $request->validated();

        $project = DB::transaction(function () use ($data, $request) {
            $project = Project::query()->create([
                'code' => $this->numbers->next('PRJ'),
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'pic_id' => $data['pic_id'],
                'start_date' => $data['start_date'],
                'target_date' => $data['target_date'] ?? null,
                'status' => $data['status'] ?? ProjectStatus::BelumDimulai->value,
                'notes' => $data['notes'] ?? null,
                'created_by' => $request->user()->id,
            ]);

            $members = array_values(array_unique([...($data['members'] ?? []), (int) $data['pic_id']]));
            $project->members()->sync($members);

            return $project;
        });

        return ApiResponse::success('Proyek disimpan.', [
            'id' => $project->id,
            'code' => $project->code,
        ], 201);
    }

    public function update(ProjectRequest $request, Project $project): JsonResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($project, $data) {
            $project->update([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'pic_id' => $data['pic_id'],
                'start_date' => $data['start_date'],
                'target_date' => $data['target_date'] ?? null,
                'status' => $data['status'] ?? $project->status->value,
                'notes' => $data['notes'] ?? null,
            ]);

            $members = array_values(array_unique([...($data['members'] ?? []), (int) $data['pic_id']]));
            $project->members()->sync($members);
        });

        return ApiResponse::success('Proyek diperbarui.');
    }

    public function destroy(Project $project): JsonResponse
    {
        Gate::authorize('delete', $project);

        $hasChildren = $project->orders()->exists()
            || $project->expenses()->exists()
            || $project->returns()->exists()
            || $project->complaints()->exists()
            || $project->losses()->exists();

        if ($hasChildren) {
            return ApiResponse::error(
                'Proyek memiliki data turunan sehingga tidak dapat dihapus. Arsipkan proyek ini.',
                422,
                ['project' => 'Proyek memiliki data turunan sehingga tidak dapat dihapus.'],
            );
        }

        DB::transaction(function () use ($project) {
            $project->members()->detach();
            $project->delete();
        });

        return ApiResponse::success('Proyek dihapus.');
    }

    public function archive(Project $project): JsonResponse
    {
        Gate::authorize('archive', $project);

        $project->update(['archived_at' => $project->archived_at === null ? now() : null]);

        return ApiResponse::success($project->archived_at === null ? 'Proyek diaktifkan kembali.' : 'Proyek diarsipkan.');
    }

    public function complete(Project $project): JsonResponse
    {
        Gate::authorize('complete', $project);

        $barriers = $this->projects->completionBarriers($project);

        if ($barriers !== []) {
            return ApiResponse::error('Proyek belum dapat diselesaikan.', 422, ['project' => $barriers]);
        }

        $this->projects->complete($project, request()->user());

        return ApiResponse::success('Proyek diselesaikan.');
    }

    public function cancel(ReasonRequest $request, Project $project): JsonResponse
    {
        $data = $request->validated();

        $this->projects->cancel($project, $data['reason'], $request->user());

        return ApiResponse::success('Proyek dibatalkan.');
    }

    public function reopen(ReasonRequest $request, Project $project): JsonResponse
    {
        $data = $request->validated();

        $this->projects->reopen($project, $data['reason'], $request->user());

        return ApiResponse::success('Proyek dibuka kembali.');
    }

    public function bulk(ProjectBulkRequest $request): JsonResponse
    {
        $data = $request->validated();

        $projects = Project::query()->visibleTo($request->user())->whereIn('id', $data['ids'])->get();
        $processed = 0;

        foreach ($projects as $project) {
            if ($data['action'] === 'archive' && $request->user()->can('archive', $project)) {
                $project->update(['archived_at' => now()]);
                $processed++;
            } elseif ($data['action'] === 'unarchive' && $request->user()->can('archive', $project)) {
                $project->update(['archived_at' => null]);
                $processed++;
            } elseif ($data['action'] === 'berjalan' && $request->user()->can('update', $project) && ! $project->isLocked()) {
                $project->update(['status' => ProjectStatus::Berjalan]);
                $processed++;
            } elseif ($data['action'] === 'delete' && $request->user()->can('delete', $project)) {
                $hasChildren = $project->orders()->exists()
                    || $project->expenses()->exists()
                    || $project->returns()->exists()
                    || $project->complaints()->exists()
                    || $project->losses()->exists();

                if (! $hasChildren) {
                    DB::transaction(function () use ($project) {
                        $project->members()->detach();
                        $project->delete();
                    });
                    $processed++;
                }
            }
        }

        return ApiResponse::success("{$processed} proyek diproses.", ['processed' => $processed]);
    }
}
