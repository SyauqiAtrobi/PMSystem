<?php

namespace App\Http\Controllers;

use App\Enums\AttachmentCategory;
use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Enums\ProjectStatus;
use App\Enums\RoleName;
use App\Enums\TaskStatus;
use App\Models\ActivityLog;
use App\Models\Attachment;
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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(private FinanceReportService $finance) {}

    public function index(Request $request): View
    {
        return view('dashboard.index', $this->payload($request->user()) + [
            'canSeeBoard' => $request->user()->hasPermission(Permission::ProjectsView)
                || $request->user()->hasPermission(Permission::OrdersView),
            'canSeeAmounts' => $request->user()->hasPermission(Permission::AmountsView),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        return ApiResponse::success('Data dashboard dimuat.', $this->payload($request->user()));
    }

    public function board(Request $request): JsonResponse
    {
        $user = $request->user();
        $canSeeOrders = $user->hasPermission(Permission::OrdersView);
        $canSeeProjects = $user->hasPermission(Permission::ProjectsView);
        $canSeeAmounts = $user->hasPermission(Permission::AmountsView);

        if (! $canSeeOrders && ! $canSeeProjects) {
            return ApiResponse::success('Board dimuat.', [
                'month' => now()->format('Y-m'),
                'projects_kanban' => [],
                'status_kanban' => [],
                'calendar' => [],
            ]);
        }

        $monthParam = (string) $request->query('month', now()->format('Y-m'));
        try {
            $monthStart = Carbon::createFromFormat('Y-m', $monthParam)->startOfMonth();
        } catch (\Throwable) {
            $monthStart = now()->startOfMonth();
        }
        $monthEnd = $monthStart->copy()->endOfMonth();

        $projects = Project::query()
            ->visibleTo($user)
            ->whereNull('archived_at')
            ->where('status', '!=', ProjectStatus::Dibatalkan->value)
            ->orderByRaw('target_date IS NULL')
            ->orderBy('target_date')
            ->orderBy('id')
            ->with([
                'orders' => fn ($q) => $q->whereNull('cancelled_at')
                    ->withCount(['items', 'items as checked_count' => fn ($i) => $i->whereNotNull('checked_at')])
                    ->withSum('items as total_qty', 'qty')
                    ->withSum('items as items_amount', DB::raw('qty * unit_price'))
                    ->orderBy('id'),
            ])
            ->get();

        $orderIds = $projects->flatMap->orders->pluck('id')->all();
        $attachmentsByOrder = $orderIds === []
            ? collect()
            : Attachment::query()
                ->where('attachable_type', Order::class)
                ->whereIn('attachable_id', $orderIds)
                ->orderBy('id')
                ->get()
                ->groupBy('attachable_id');

        $formatOrderCard = function (Order $order, Project $project) use ($attachmentsByOrder, $canSeeAmounts, $user): array {
            $atts = $attachmentsByOrder->get($order->id, collect());
            $preview = $atts->first(fn (Attachment $a) => $a->category === AttachmentCategory::Spk && str_starts_with((string) $a->mime, 'image/'))
                ?? $atts->first(fn (Attachment $a) => str_starts_with((string) $a->mime, 'image/'));

            $next = $order->status->next();
            $canAdvance = $next !== null
                && $next !== OrderStatus::Selesai
                && ! $order->isCancelled()
                && ! $order->isCompleted()
                && $user->can('progress', $order);

            $card = [
                'id' => $order->id,
                'code' => $order->code,
                'invoice_code' => $order->invoice_code,
                'company_name' => $order->company_name,
                'pic_name' => $order->pic_name,
                'project_id' => $project->id,
                'project_name' => $project->name,
                'project_code' => $project->code,
                'deadline' => $project->target_date?->toDateString(),
                'overdue' => $project->target_date !== null && $project->target_date->isPast() && ! $order->isCompleted(),
                'created_at' => $order->created_at?->toDateTimeString(),
                'status' => $order->status->value,
                'status_label' => $order->status->label(),
                'status_badge' => $order->status->badge(),
                'qty' => round((float) ($order->total_qty ?? 0), 3),
                'items_count' => (int) ($order->items_count ?? 0),
                'checked_count' => (int) ($order->checked_count ?? 0),
                'attachments_count' => $atts->count(),
                'preview_url' => $preview !== null ? route('attachments.show', $preview) : null,
                'preview_name' => $preview?->original_name,
                'url' => route('orders.show', $order),
                'can_advance' => $canAdvance,
                'next_status' => $canAdvance ? $next->value : null,
                'next_label' => $canAdvance ? $next->label() : null,
            ];

            if ($canSeeAmounts) {
                $goods = $order->package_price !== null && (float) $order->package_price > 0
                    ? round((float) $order->package_price * (float) ($order->package_qty ?: 1), 2)
                    : round((float) ($order->items_amount ?? 0), 2);
                $subtotal = round($goods + (float) ($order->shipping_cost ?? 0), 2);
                $tax = (float) ($order->tax_percent ?? 0) > 0
                    ? round($subtotal * (float) $order->tax_percent / 100, 2)
                    : round((float) ($order->tax_amount ?? 0), 2);
                $card['grand_total'] = round($subtotal + $tax, 2);
            }

            return $card;
        };

        $projectsKanban = [];
        $allOrderCards = [];
        $calendarEvents = [];

        foreach ($projects as $project) {
            $orderCards = $canSeeOrders
                ? $project->orders->map(fn (Order $o) => $formatOrderCard($o, $project))->values()->all()
                : [];

            $projectQty = round((float) collect($orderCards)->sum('qty'), 3);

            if ($project->status !== ProjectStatus::Selesai) {
                $projectsKanban[] = [
                    'id' => $project->id,
                    'code' => $project->code,
                    'name' => $project->name,
                    'deadline' => $project->target_date?->toDateString(),
                    'overdue' => $project->target_date !== null && $project->target_date->isPast() && ! $project->isLocked(),
                    'status' => $project->status->value,
                    'status_label' => $project->status->label(),
                    'status_badge' => $project->status->badge(),
                    'total_qty' => $projectQty,
                    'orders_count' => count($orderCards),
                    'url' => route('projects.show', $project),
                    'orders' => $orderCards,
                ];
            }

            foreach ($orderCards as $card) {
                $allOrderCards[] = $card;
            }

            // Event kalender: pakai deadline proyek bila ada; untuk proyek tanpa order tetap tampil sebagai jadwal proyek.
            if ($project->target_date !== null && $project->target_date->betweenIncluded($monthStart, $monthEnd)) {
                $dateKey = $project->target_date->toDateString();
                if ($orderCards !== []) {
                    foreach ($orderCards as $card) {
                        $calendarEvents[$dateKey][] = [
                            'title' => $card['code'].' · '.$card['company_name'],
                            'subtitle' => $project->name,
                            'qty' => $card['qty'],
                            'status' => $card['status'],
                            'status_label' => $card['status_label'],
                            'overdue' => $card['overdue'],
                            'url' => $card['url'],
                        ];
                    }
                } else {
                    $calendarEvents[$dateKey][] = [
                        'title' => $project->code.' · '.$project->name,
                        'subtitle' => $project->status->label(),
                        'qty' => 0,
                        'status' => $project->status === ProjectStatus::Selesai ? 'selesai' : 'order_baru',
                        'status_label' => $project->status->label(),
                        'overdue' => $project->target_date->isPast() && ! $project->isLocked(),
                        'url' => route('projects.show', $project),
                    ];
                }
            }
        }

        $statusKanban = [];
        if ($canSeeOrders) {
            $grouped = collect($allOrderCards)->groupBy('status');
            foreach (OrderStatus::pipeline() as $status) {
                $cards = $grouped->get($status->value, collect())->values()->all();
                $statusKanban[] = [
                    'status' => $status->value,
                    'label' => $status->label(),
                    'badge' => $status->badge(),
                    'count' => count($cards),
                    'cards' => $cards,
                ];
            }
        }

        return ApiResponse::success('Board dimuat.', [
            'month' => $monthStart->format('Y-m'),
            'month_label' => $monthStart->translatedFormat('F Y'),
            'days_in_month' => $monthStart->daysInMonth,
            'start_weekday' => $monthStart->dayOfWeekIso, // 1 = Senin .. 7 = Minggu
            'today' => now()->toDateString(),
            'projects_kanban' => $projectsKanban,
            'status_kanban' => $statusKanban,
            'calendar' => $calendarEvents,
        ]);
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
