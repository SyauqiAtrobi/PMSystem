<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Http\Controllers\Concerns\PaginatesLists;
use App\Http\Requests\FinancialCategoryStoreRequest;
use App\Http\Requests\FinancialCategoryUpdateRequest;
use App\Http\Requests\FinancialTransactionRequest;
use App\Http\Requests\ListRequest;
use App\Http\Requests\ReasonRequest;
use App\Models\Attachment;
use App\Models\FinancialCategory;
use App\Models\FinancialTransaction;
use App\Models\Order;
use App\Models\Project;
use App\Models\User;
use App\Services\FinanceReportService;
use App\Services\FinancialTransactionService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class FinancialReportController extends Controller
{
    use PaginatesLists;

    public function __construct(
        private FinanceReportService $finance,
        private FinancialTransactionService $transactions,
    ) {}

    public function index(Request $request): View
    {
        $this->authorizeReport();

        $user = $request->user();
        $projects = Project::query()->visibleTo($user)->orderBy('name')->get(['id', 'name', 'code', 'status', 'archived_at']);
        $canManage = $user->hasPermission(Permission::FinanceManage);

        return view('financial-reports.index', [
            'projects' => $projects,
            'orders' => $canManage
                ? Order::query()->whereIn('project_id', $projects->modelKeys())->orderByDesc('id')->get(['id', 'code', 'project_id'])
                : collect(),
            'categories' => FinancialCategory::query()->orderBy('type')->orderBy('name')->get(),
            'canManage' => $canManage,
            'canRecordExpense' => $user->hasPermission(Permission::ExpensesManage),
        ]);
    }

    /**
     * Ringkasan dikirim bersama daftar agar kartu dan tabel selalu memakai filter yang sama (AC-FINANCE-004).
     */
    public function data(Request $request): JsonResponse
    {
        $this->authorizeReport();

        $user = $request->user();
        $filters = $this->filters($request);
        $paginator = $this->finance->ledger($filters, $this->perPage());
        $transactions = FinancialTransaction::query()
            ->with(['order:id,code', 'creator:id,name', 'attachments', 'project'])
            ->findMany(collect($paginator->items())->where('source', 'umum')->pluck('id'))
            ->keyBy('id');

        return $this->listResponse($paginator, function (object $row) use ($user, $transactions): array {
            $transaction = $row->source === 'umum' ? $transactions[$row->id] : null;

            return [
                'id' => $row->id,
                'source' => $row->source,
                'source_label' => match ($row->source) {
                    'proyek' => 'Proyek',
                    'umum' => 'Transaksi Umum',
                    'refund' => 'Refund',
                    default => $row->source,
                },
                'source_url' => $this->sourceUrl($row, $user),
                'code' => $row->code,
                'date' => $row->date,
                'amount' => (float) $row->amount,
                'description' => $row->description,
                'project' => $row->project_name,
                'project_id' => $row->project_id,
                'type' => $row->type,
                'type_label' => $row->type === 'masuk' ? 'Masuk' : 'Keluar',
                'category' => $row->category_name,
                'category_id' => $row->category_id,
                'order_id' => $transaction?->order_id,
                'order' => $transaction?->order?->code,
                'creator' => $transaction?->creator?->name,
                'files' => $transaction?->attachments->map(fn (Attachment $file) => [
                    'id' => $file->id,
                    'name' => $file->original_name,
                    'url' => route('attachments.show', $file),
                ])->all() ?? [],
                'can_edit' => $transaction !== null && $user->can('update', $transaction),
            ];
        }, ['summary' => $this->finance->cashSummary($filters)]);
    }

    public function summary(Request $request): JsonResponse
    {
        $this->authorizeReport();

        return ApiResponse::success('Ringkasan kas dimuat.', $this->finance->cashSummary($this->filters($request)));
    }

    private function authorizeReport(): void
    {
        Gate::authorize(Permission::FinanceView->value);
        Gate::authorize(Permission::AmountsView->value);
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(Request $request): array
    {
        return ['visible_to' => $request->user()] + app(ListRequest::class)->validated();
    }

    /**
     * Baris dari modul lain hanya dikoreksi di sumbernya (BR-29).
     */
    private function sourceUrl(object $row, User $user): ?string
    {
        return match (true) {
            $row->source === 'proyek' && $user->hasPermission(Permission::ExpensesManage) => route('expenses.show', $row->id),
            $row->source === 'refund' && $row->return_id !== null && $user->hasPermission(Permission::ReturnsManage) => route('returns.show', $row->return_id),
            $row->source === 'refund' && $user->hasPermission(Permission::RefundsManage) => route('returns.index', ['tab' => 'refunds', 'search' => $row->code]),
            default => null,
        };
    }

    public function store(FinancialTransactionRequest $request): JsonResponse
    {
        $transaction = $this->transactions->record($request->validated(), $request->user());

        return ApiResponse::success('Transaksi dicatat.', [
            'id' => $transaction->id,
            'code' => $transaction->code,
        ], 201);
    }

    public function update(FinancialTransactionRequest $request, FinancialTransaction $transaction): JsonResponse
    {
        $this->transactions->update($transaction, $request->validated(), $request->user());

        return ApiResponse::success('Transaksi diperbarui.');
    }

    public function void(ReasonRequest $request, FinancialTransaction $transaction): JsonResponse
    {
        $this->transactions->void($transaction, $request->validated('reason'), $request->user());

        return ApiResponse::success('Transaksi dibatalkan.');
    }

    public function categories(): JsonResponse
    {
        Gate::authorize(Permission::FinanceManage->value);

        return ApiResponse::success('Kategori dimuat.', [
            'items' => FinancialCategory::query()->orderBy('type')->orderBy('name')->get()->map(fn (FinancialCategory $category) => [
                'id' => $category->id,
                'name' => $category->name,
                'type' => $category->type->value,
                'type_label' => $category->type->label(),
                'is_active' => $category->is_active,
            ])->all(),
        ]);
    }

    public function storeCategory(FinancialCategoryStoreRequest $request): JsonResponse
    {
        $data = $request->validated();

        $category = FinancialCategory::query()->create($data + ['is_active' => true]);

        return ApiResponse::success('Kategori ditambahkan.', ['id' => $category->id], 201);
    }

    public function updateCategory(FinancialCategoryUpdateRequest $request, FinancialCategory $category): JsonResponse
    {
        $data = $request->validated();

        $category->update($data);

        return ApiResponse::success('Kategori diperbarui.');
    }
}
