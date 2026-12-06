<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Http\Controllers\Concerns\PaginatesLists;
use App\Http\Requests\ComplaintStoreRequest;
use App\Http\Requests\ComplaintUpdateRequest;
use App\Http\Requests\ListRequest;
use App\Models\Complaint;
use App\Models\Project;
use App\Services\ActivityLogger;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ComplaintController extends Controller
{
    use PaginatesLists;

    public function __construct(private ActivityLogger $logger) {}

    public function index(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        $filters = app(ListRequest::class)->validated();
        $query = Complaint::query()->where('project_id', $project->id)->with(['order:id,code', 'creator:id,name']);

        if ($search = trim($filters['search'] ?? '')) {
            $query->where(fn (Builder $builder) => $builder->where('description', 'like', "%{$search}%")
                ->orWhere('resolution', 'like', "%{$search}%")
                ->orWhereHas('order', fn (Builder $order) => $order->where('code', 'like', "%{$search}%")));
        }

        if ($status = $filters['status'] ?? null) {
            $query->where('status', $status);
        }

        $canOpenOrder = $request->user()->hasPermission(Permission::OrdersView);

        return $this->listResponse(
            $this->sortList($query, ['complaint_date', 'status'], 'complaint_date')->paginate($this->perPage()),
            fn (Complaint $complaint) => $this->transform($complaint, $canOpenOrder),
        );
    }

    public function store(ComplaintStoreRequest $request, Project $project): JsonResponse
    {
        $data = $request->validated();

        $complaint = Project::writable($project->id, function () use ($data, $project, $request): Complaint {
            $complaint = $project->complaints()->create([
                'order_id' => $data['order_id'] ?? null,
                'complaint_date' => $data['complaint_date'],
                'description' => $data['description'],
                'status' => $data['status'] ?? 'baru',
                'resolution' => $data['resolution'] ?? null,
                'created_by' => $request->user()->id,
            ]);
            $this->logger->log('complaint.created', $complaint, ['status' => $complaint->status]);

            return $complaint;
        });

        return ApiResponse::success('Komplain dicatat.', [
            'id' => $complaint->id,
        ], 201);
    }

    public function update(ComplaintUpdateRequest $request, Complaint $complaint): JsonResponse
    {
        $data = $request->validated();

        Project::writable($complaint->project_id, function () use ($complaint, $data): void {
            $complaint->update($data);
            $this->logger->log('complaint.updated', $complaint, $complaint->getChanges());
        });

        return ApiResponse::success('Komplain diperbarui.');
    }

    /**
     * @return array<string, mixed>
     */
    private function transform(Complaint $complaint, bool $canOpenOrder): array
    {
        return [
            'id' => $complaint->id,
            'complaint_date' => $complaint->complaint_date?->toDateString(),
            'description' => $complaint->description,
            'status' => $complaint->status,
            'status_label' => $complaint->statusLabel(),
            'status_badge' => $complaint->statusBadge(),
            'resolution' => $complaint->resolution,
            'order' => $complaint->order?->code,
            'order_id' => $complaint->order_id,
            'order_url' => $canOpenOrder && $complaint->order_id !== null ? route('orders.show', $complaint->order_id) : null,
            'creator' => $complaint->creator?->name,
        ];
    }
}
