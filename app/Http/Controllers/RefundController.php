<?php

namespace App\Http\Controllers;

use App\Enums\AttachmentCategory;
use App\Enums\Permission;
use App\Enums\RefundStatus;
use App\Http\Controllers\Concerns\HidesAmounts;
use App\Http\Controllers\Concerns\PaginatesLists;
use App\Http\Requests\RefundRealizeRequest;
use App\Http\Requests\RefundRequest;
use App\Http\Requests\RefundUpdateRequest;
use App\Models\Attachment;
use App\Models\Refund;
use App\Services\AttachmentService;
use App\Services\ReturnService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class RefundController extends Controller
{
    use HidesAmounts, PaginatesLists;

    public function __construct(private ReturnService $returns, private AttachmentService $attachments) {}

    public function data(Request $request): JsonResponse
    {
        Gate::authorize(Permission::RefundsManage->value);

        $perPage = $this->perPage();

        $query = Refund::query()
            ->whereHas('project', fn ($project) => $project->visibleTo($request->user()))
            ->with(['project', 'stockReturn:id,code,type', 'attachments']);

        if ($projectId = $request->query('project_id')) {
            $query->where('project_id', $projectId);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($direction = $request->query('direction')) {
            $query->where('direction', $direction);
        }

        if ($search = trim((string) $request->query('search'))) {
            $query->where('code', 'like', "%{$search}%");
        }

        $canSeeAmounts = $this->canSeeAmounts($request);
        $paginator = $this->sortList($query, $canSeeAmounts ? ['code', 'amount'] : ['code'])->paginate($perPage);
        $canOpenReturn = $request->user()->hasPermission(Permission::ReturnsManage);

        return $this->listResponse($paginator, fn (Refund $refund) => $this->hideAmounts($canSeeAmounts, [
            'id' => $refund->id,
            'code' => $refund->code,
            'project' => $refund->project?->name,
            'project_id' => $refund->project_id,
            'return' => $refund->stockReturn?->code,
            'return_id' => $refund->return_id,
            'url' => route('refunds.show', $refund),
            'return_url' => $canOpenReturn && $refund->return_id !== null ? route('returns.show', $refund->return_id) : null,
            'files' => $refund->attachments
                ->filter(fn (Attachment $attachment) => $request->user()->can('view', $attachment))
                ->map(fn (Attachment $attachment) => ['name' => $attachment->original_name, 'url' => route('attachments.show', $attachment)])
                ->values(),
            'kind' => $refund->kind->value,
            'kind_label' => $refund->kind->label(),
            'direction' => $refund->direction->value,
            'direction_label' => $refund->direction->label(),
            'amount' => (float) $refund->amount,
            'status' => $refund->status->value,
            'status_label' => $refund->status->label(),
            'status_badge' => $refund->status->badge(),
            'realized_date' => $refund->realized_date?->toDateString(),
            'notes' => $refund->notes,
            'can_realize' => ! $refund->project->isLocked() && $refund->status === RefundStatus::Diproses,
        ], ['amount']));
    }

    public function show(Request $request, Refund $refund): View
    {
        Gate::authorize('view', $refund);

        $user = $request->user();
        $refund->load(['project', 'stockReturn', 'attachments.uploader:id,name', 'creator:id,name']);

        return view('refunds.show', [
            'refund' => $refund,
            'actionable' => $refund->status === RefundStatus::Diproses && ! $refund->project->isLocked(),
            'canSeeAmounts' => $user->hasPermission(Permission::AmountsView),
            'canOpenReturn' => $user->hasPermission(Permission::ReturnsManage),
        ]);
    }

    public function update(RefundUpdateRequest $request, Refund $refund): JsonResponse
    {
        $this->returns->updateRefund($refund, $request->validated(), $request->user());

        return ApiResponse::success('Refund diperbarui.');
    }

    public function store(RefundRequest $request): JsonResponse
    {
        $data = $request->validated();

        $refund = $this->returns->createRefund($data, $request->user());

        return ApiResponse::success('Refund dicatat.', ['id' => $refund->id, 'code' => $refund->code], 201);
    }

    public function realize(RefundRealizeRequest $request, Refund $refund): JsonResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($data, $refund, $request): void {
            $this->returns->realizeRefund($refund, $data['realized_date'], $request->user());

            if (isset($data['file'])) {
                $this->attachments->store($refund, $data['file'], AttachmentCategory::Nota, $request->user());
            }
        });

        return ApiResponse::success('Refund direalisasikan.');
    }

    public function cancel(Request $request, Refund $refund): JsonResponse
    {
        Gate::authorize('manage', $refund);

        $this->returns->cancelRefund($refund, $request->user());

        return ApiResponse::success('Refund dibatalkan.');
    }
}
