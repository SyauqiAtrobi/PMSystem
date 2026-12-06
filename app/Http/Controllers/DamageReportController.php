<?php

namespace App\Http\Controllers;

use App\Enums\AttachmentCategory;
use App\Enums\LossStatus;
use App\Enums\LossType;
use App\Enums\Permission;
use App\Http\Controllers\Concerns\HidesAmounts;
use App\Http\Controllers\Concerns\PaginatesLists;
use App\Http\Requests\AttachmentRequest;
use App\Http\Requests\LossReportRequest;
use App\Http\Requests\LossUpdateRequest;
use App\Http\Requests\LossVerifyRequest;
use App\Http\Requests\ReasonRequest;
use App\Models\LossRecord;
use App\Models\Project;
use App\Models\StockLot;
use App\Services\AttachmentService;
use App\Services\LossService;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DamageReportController extends Controller
{
    use HidesAmounts, PaginatesLists;

    public function __construct(private LossService $losses, private AttachmentService $attachments) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', LossRecord::class);

        return view('damage-reports.index', [
            'projects' => Project::query()->visibleTo($request->user())
                ->whereNull('archived_at')
                ->orderBy('name')
                ->get(['id', 'name', 'code', 'status']),
            'lots' => StockLot::reportableBy($request->user())->get(),
            'canManage' => $request->user()->hasPermission(Permission::LossesManage),
            'canSeeAmounts' => $this->canSeeAmounts($request),
        ]);
    }

    /**
     * M07 hanya menampilkan jenis kerusakan (BR-24). Jenis lain terlihat pada proyeknya.
     */
    public function data(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', LossRecord::class);

        return $this->lossList($request, LossRecord::query()->where('type', LossType::Kerusakan->value));
    }

    /**
     * @param  Builder<LossRecord>  $query
     */
    private function lossList(Request $request, Builder $query): JsonResponse
    {
        $query->visibleTo($request->user())->with(['project:id,code,name,status', 'lot:id,name,unit', 'reporter:id,name']);

        foreach (['project_id', 'status', 'type'] as $filter) {
            if ($value = $request->query($filter)) {
                $query->where($filter, $value);
            }
        }

        if ($from = $request->date('from')) {
            $query->whereDate('incident_date', '>=', $from);
        }

        if ($to = $request->date('to')) {
            $query->whereDate('incident_date', '<=', $to);
        }

        if ($search = trim((string) $request->query('search'))) {
            $query->where(fn (Builder $builder) => $builder->where('code', 'like', "%{$search}%")
                ->orWhere('item_name', 'like', "%{$search}%"));
        }

        $canSeeAmounts = $this->canSeeAmounts($request);
        $totals = (clone $query)->toBase()->selectRaw(
            "count(*) as total,
            coalesce(sum(case when status = 'dilaporkan' and voided_at is null then 1 else 0 end), 0) as waiting,
            coalesce(sum(case when status = 'diverifikasi' and voided_at is null then amount else 0 end), 0) as verified",
        )->first();
        $summary = $this->hideAmounts($canSeeAmounts, [
            'total' => (int) $totals->total,
            'waiting' => (int) $totals->waiting,
            'verified' => round((float) $totals->verified, 2),
        ], ['verified']);
        $paginator = $this->sortList(
            $query,
            ['code', 'incident_date', 'qty', ...($canSeeAmounts ? ['amount'] : [])],
            'incident_date',
        )->paginate($this->perPage());

        return $this->listResponse($paginator, fn (LossRecord $loss) => $this->transform($loss, $canSeeAmounts) + [
            'can_edit' => $loss->voided_at === null && ! $loss->project?->isLocked() && $request->user()->can('update', $loss),
        ], ['summary' => $summary]);
    }

    public function show(Request $request, LossRecord $loss): View
    {
        Gate::authorize('view', $loss);

        $editable = $loss->voided_at === null && ! $loss->project?->isLocked();

        return view('damage-reports.show', [
            'loss' => $loss->load(['project', 'lot.project:id,name', 'reporter:id,name', 'verifier:id,name', 'stockReturn:id,code', 'attachments.uploader:id,name']),
            'canSeeAmounts' => $this->canSeeAmounts($request),
            'canReview' => $editable && $loss->status === LossStatus::Dilaporkan && $request->user()->can('manage', $loss),
            'canVoid' => $editable && $loss->status === LossStatus::Diverifikasi && ! $loss->isAutomatic() && $request->user()->can('manage', $loss),
            'canEdit' => $editable && $request->user()->can('update', $loss),
            'canAttach' => $editable && $request->user()->can('attach', $loss),
            'canOpenReturn' => $request->user()->hasPermission(Permission::ReturnsManage),
        ]);
    }

    public function store(LossReportRequest $request): JsonResponse
    {
        return $this->report($request, $request->validated());
    }

    public function attach(AttachmentRequest $request, LossRecord $loss): JsonResponse
    {
        $attachment = $this->attachments->store($loss, $request->validated('file'), AttachmentCategory::Kerusakan, $request->user());

        return ApiResponse::success('Foto diunggah.', ['id' => $attachment->id], 201);
    }

    /**
     * Laporan pemilik izin kerugian dapat langsung diverifikasi (FR-07.2).
     *
     * @param  array<string, mixed>  $data
     */
    private function report(LossReportRequest $request, array $data): JsonResponse
    {
        $user = $request->user();

        $loss = DB::transaction(function () use ($data, $user): LossRecord {
            $loss = $this->losses->report($data, $user, $user->hasPermission(Permission::AmountsView));

            if (isset($data['file'])) {
                $this->attachments->store($loss, $data['file'], AttachmentCategory::Kerusakan, $user);
            }

            return ($data['verify'] ?? false) && $user->can('manage', $loss)
                ? $this->losses->verify($loss, $user)
                : $loss;
        });

        return ApiResponse::success(
            $loss->isVerified() ? 'Kerusakan dicatat dan diverifikasi.' : 'Kerusakan dilaporkan.',
            ['id' => $loss->id, 'code' => $loss->code],
            201,
        );
    }

    public function update(LossUpdateRequest $request, LossRecord $loss): JsonResponse
    {
        $data = $request->validated();

        Project::writable($loss->project_id, fn () => $loss->update($data));

        return ApiResponse::success('Laporan diperbarui.');
    }

    public function verify(LossVerifyRequest $request, LossRecord $loss): JsonResponse
    {
        $this->losses->verify($loss, $request->user(), $request->amount());

        return ApiResponse::success('Kerugian diverifikasi.');
    }

    public function reject(ReasonRequest $request, LossRecord $loss): JsonResponse
    {
        $data = $request->validated();

        $this->losses->reject($loss, $data['reason'], $request->user());

        return ApiResponse::success('Kerugian ditolak.');
    }

    public function void(ReasonRequest $request, LossRecord $loss): JsonResponse
    {
        $data = $request->validated();

        $this->losses->void($loss, $data['reason'], $request->user());

        return ApiResponse::success('Kerugian dibatalkan.');
    }

    public function projectLosses(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('view', $project);
        Gate::authorize('viewAny', LossRecord::class);

        return $this->lossList($request, LossRecord::query()->where('project_id', $project->id));
    }

    public function storeForProject(LossReportRequest $request, Project $project): JsonResponse
    {
        return $this->report($request, ['project_id' => $project->id] + $request->validated());
    }

    /**
     * @return array<string, mixed>
     */
    private function transform(LossRecord $loss, bool $canSeeAmounts): array
    {
        return $this->hideAmounts($canSeeAmounts, [
            'id' => $loss->id,
            'code' => $loss->code,
            'type' => $loss->type->value,
            'type_label' => $loss->type->label(),
            'project' => $loss->project?->name,
            'project_id' => $loss->project_id,
            'lot' => $loss->lot?->name,
            'lot_id' => $loss->stock_lot_id,
            'item_name' => $loss->item_name,
            'qty' => $loss->qty,
            'unit' => $loss->lot?->unit,
            'reporter' => $loss->reporter?->name,
            'amount' => (float) $loss->amount,
            'incident_date' => $loss->incident_date?->toDateString(),
            'cause' => $loss->cause,
            'description' => $loss->description,
            'status' => $loss->status->value,
            'status_label' => $loss->status->label(),
            'status_badge' => $loss->status->badge(),
            'voided' => $loss->voided_at !== null,
            'void_reason' => $loss->void_reason,
        ], ['amount']);
    }
}
