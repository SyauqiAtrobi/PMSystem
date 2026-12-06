<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Enums\ProjectStatus;
use App\Enums\RoleName;
use App\Enums\TaskStatus;
use App\Models\ActivityLog;
use App\Models\DailyTask;
use App\Models\ExpenseItem;
use App\Models\Order;
use App\Models\Project;
use App\Models\User;
use App\Services\FinanceReportService;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(private FinanceReportService $finance) {}

    public function index(Request $request): View
    {
        return view('dashboard.index', $this->payload($request->user()));
    }

    public function data(Request $request): JsonResponse
    {
        return ApiResponse::success('Data dashboard dimuat.', $this->payload($request->user()));
    }

    /**
     * Setiap bagian hanya dikirim bila pengguna boleh membuka daftar sumbernya.
     *
     * @return array<string, mixed>
     */
    private function payload(User $user): array
    {
        $canSeeOrders = $user->hasPermission(Permission::OrdersView);
        $canSeeTasks = $user->hasPermission(Permission::TasksUpdateOwn) || $user->hasPermission(Permission::TasksManage);

        return [
            'cards' => $this->cards($user, $canSeeOrders, $canSeeTasks),
            'money' => $this->money($user),
            'tasks' => $canSeeTasks ? $this->tasks($user) : null,
            'activity' => $this->activity($user),
            'order_status' => $canSeeOrders
                ? Order::query()
                    ->visibleTo($user)
                    ->whereNull('cancelled_at')
                    ->select('status', DB::raw('COUNT(*) as total'))
                    ->groupBy('status')
                    ->pluck('total', 'status')
                    ->all()
                : null,
        ];
    }

    /**
     * Angka kartu sama dengan jumlah baris pada daftar yang ditautkan.
     *
     * @return array<string, int>
     */
    private function cards(User $user, bool $canSeeOrders, bool $canSeeTasks): array
    {
        $cards = [];

        if ($user->hasPermission(Permission::ProjectsView)) {
            $cards['projects_running'] = Project::query()->visibleTo($user)
                ->whereNull('archived_at')
                ->where('status', ProjectStatus::Berjalan->value)
                ->count();
        }

        if ($canSeeOrders) {
            $cards['orders_active'] = Order::query()->visibleTo($user)->active()->count();
        }

        if ($canSeeTasks) {
            $cards['tasks_open'] = $this->openTasks($user)->count();
        }

        if ($user->hasPermission(Permission::ReceiptsRecord)) {
            $cards['undelivered'] = ExpenseItem::query()
                ->awaitingDelivery()
                ->whereHas('expense.project', fn (Builder $project) => $project->visibleTo($user))
                ->count();
        }

        return $cards;
    }

    /**
     * Izinnya sama dengan laporan Keuangan (kas) dan Profit (penjualan).
     *
     * @return array<string, mixed>|null
     */
    private function money(User $user): ?array
    {
        $withCash = $user->hasPermission(Permission::FinanceView);
        $withSales = $user->hasPermission(Permission::ReportsProfit);

        if (! $user->hasPermission(Permission::AmountsView) || (! $withCash && ! $withSales)) {
            return null;
        }

        $series = $this->finance->monthlySeries($user, $withCash, $withSales);
        $current = $series[array_key_last($series)];

        return ($withSales ? ['sales_month' => $current['sales']] : [])
            + ($withCash ? ['income_month' => $current['income'], 'expense_month' => $current['expense']] : [])
            + ['from' => $current['from'], 'to' => $current['to'], 'series' => $series];
    }

    /**
     * @return Builder<DailyTask>
     */
    private function openTasks(User $user): Builder
    {
        return DailyTask::query()
            ->where('assignee_id', $user->id)
            ->where('status', '!=', TaskStatus::Selesai->value);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function tasks(User $user): array
    {
        return $this->openTasks($user)
            ->with('project:id,name')
            ->orderByRaw('deadline IS NULL')
            ->orderBy('deadline')
            ->orderBy('id')
            ->limit(5)
            ->get()
            ->map(fn (DailyTask $task) => [
                'id' => $task->id,
                'title' => $task->title,
                'project' => $task->project?->name,
                'deadline' => $task->deadline?->toDateTimeString(),
                'overdue' => $task->isOverdue(),
                'status_label' => $task->status->label(),
                'status_badge' => $task->status->badge(),
            ])->all();
    }

    /**
     * Hanya nama kejadian; isi perubahan tidak dikirim karena dapat memuat nominal.
     *
     * @return array<int, array<string, mixed>>
     */
    private function activity(User $user): array
    {
        $projects = Project::query()->visibleTo($user)->select('id');

        return ActivityLog::query()
            ->with(['user:id,name', 'project:id,name'])
            ->where(fn (Builder $log) => $log
                ->whereIn('project_id', $projects)
                ->when(! $user->hasRole(RoleName::Staff), fn (Builder $general) => $general->orWhereNull('project_id')))
            ->latest('id')
            ->limit(8)
            ->get()
            ->map(fn (ActivityLog $log) => [
                'id' => $log->id,
                'label' => $log->label(),
                'user' => $log->user?->name,
                'project' => $log->project?->name,
                'created_at' => $log->created_at?->toDateTimeString(),
            ])->all();
    }
}
