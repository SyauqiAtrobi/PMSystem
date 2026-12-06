<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Enums\ProjectStatus;
use App\Http\Controllers\Concerns\PaginatesLists;
use App\Http\Requests\ListRequest;
use App\Models\LossRecord;
use App\Models\Project;
use App\Models\User;
use App\Services\FinanceReportService;
use App\Services\ProjectService;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ProjectReportController extends Controller
{
    use PaginatesLists;

    public function __construct(
        private FinanceReportService $finance,
        private ProjectService $projects,
    ) {}

    public function index(): View
    {
        $this->authorizeReport();

        return view('project-reports.index', ['statuses' => ProjectStatus::cases()]);
    }

    /**
     * Baris dan total rekap memakai filter yang sama. Total mencakup semua halaman.
     */
    public function data(Request $request): JsonResponse
    {
        $this->authorizeReport();

        $filters = app(ListRequest::class)->validated();
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;
        $query = Project::query()->visibleTo($request->user())->with('pic:id,name');

        if ($search = trim($filters['search'] ?? '')) {
            $query->where(fn (Builder $builder) => $builder->where('code', 'like', "%{$search}%")
                ->orWhere('name', 'like', "%{$search}%"));
        }

        if ($status = $filters['status'] ?? null) {
            $query->where('status', $status);
        }

        $summary = $this->finance->metricsTotal($query->clone()->pluck('id')->all(), $from, $to);
        $paginator = $this->sortList($query, ['code', 'name'])->paginate($this->perPage());
        $metrics = $this->finance->metricsFor(collect($paginator->items())->pluck('id')->all(), $from, $to);

        return $this->listResponse($paginator, fn (Project $project) => [
            'id' => $project->id,
            'code' => $project->code,
            'name' => $project->name,
            'pic' => $project->pic?->name,
            'status' => $project->status->value,
            'status_label' => $project->status->label(),
            'status_badge' => $project->status->badge(),
        ] + $metrics[$project->id], ['summary' => $summary]);
    }

    public function show(Request $request, Project $project): JsonResponse
    {
        $this->authorizeReport();
        Gate::authorize('view', $project);

        $period = app(ListRequest::class)->validated();
        $metrics = $this->finance->projectMetrics($project, $period['from'] ?? null, $period['to'] ?? null);
        $metrics['details'] = array_map(
            fn (array $rows): array => array_map(fn (array $row): array => $row + ['url' => $this->detailUrl($row, $request->user())], $rows),
            $metrics['details'],
        );

        return ApiResponse::success('Laporan proyek dimuat.', [
            'project' => [
                'id' => $project->id,
                'code' => $project->code,
                'name' => $project->name,
                'status' => $project->status->value,
                'status_label' => $project->status->label(),
            ],
            'metrics' => $metrics,
            'barriers' => $this->projects->completionBarriers($project),
            'reconciliation' => $this->finance->reconciliation($project->id),
        ]);
    }

    private function authorizeReport(): void
    {
        Gate::authorize(Permission::ReportsProfit->value);
        Gate::authorize(Permission::AmountsView->value);
    }

    /**
     * Tautan sumber rincian, hanya bila pengguna boleh membuka halamannya.
     *
     * @param  array<string, mixed>  $row
     */
    private function detailUrl(array $row, User $user): ?string
    {
        return match (true) {
            isset($row['order_id']) => $user->hasPermission(Permission::OrdersView) ? route('orders.show', $row['order_id']) : null,
            isset($row['return_id']) => $user->hasPermission(Permission::ReturnsManage) ? route('returns.show', $row['return_id']) : null,
            isset($row['expense_id']) => $user->hasPermission(Permission::ExpensesManage) ? route('expenses.show', $row['expense_id']) : null,
            isset($row['loss_id']) => $user->can('viewAny', LossRecord::class) ? route('damage-reports.show', $row['loss_id']) : null,
            default => null,
        };
    }
}
