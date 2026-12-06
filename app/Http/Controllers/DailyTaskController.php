<?php

namespace App\Http\Controllers;

use App\Enums\AttachmentCategory;
use App\Enums\Permission;
use App\Enums\TaskStatus;
use App\Http\Controllers\Concerns\PaginatesLists;
use App\Http\Requests\AttachmentRequest;
use App\Http\Requests\DailyTaskNoteRequest;
use App\Http\Requests\DailyTaskProgressRequest;
use App\Http\Requests\DailyTaskRequest;
use App\Models\Attachment;
use App\Models\DailyTask;
use App\Models\Project;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\AttachmentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DailyTaskController extends Controller
{
    use PaginatesLists;

    public function __construct(
        private AttachmentService $attachments,
        private ActivityLogger $logger,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', DailyTask::class);

        $canManage = $request->user()->hasPermission(Permission::TasksManage);

        return view('daily-tasks.index', [
            'users' => $canManage ? User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']) : collect(),
            'projects' => Project::query()->visibleTo($request->user())->with('members:id')->orderBy('name')->get(['id', 'name', 'code', 'pic_id']),
            'statuses' => TaskStatus::cases(),
            'canManage' => $canManage,
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', DailyTask::class);

        $perPage = $this->perPage();

        $query = DailyTask::query()->visibleTo($request->user())->with(['assignee:id,name', 'project']);

        if ($assignee = $request->query('assignee_id')) {
            $query->where('assignee_id', $assignee);
        }

        if ($projectId = $request->query('project_id')) {
            $query->where('project_id', $projectId);
        }

        if ($request->query('status') === 'terbuka') {
            $query->where('status', '!=', TaskStatus::Selesai->value);
        } elseif ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($from = $request->query('from')) {
            $query->whereDate('task_date', '>=', $from);
        }

        if ($to = $request->query('to')) {
            $query->whereDate('task_date', '<=', $to);
        }

        if ($search = trim((string) $request->query('search'))) {
            $query->where('title', 'like', "%{$search}%");
        }

        if ($request->query('mine') === '1') {
            $query->where('assignee_id', $request->user()->id);
        }

        $totals = (clone $query)->toBase()->selectRaw(
            "coalesce(sum(case when status != 'selesai' then 1 else 0 end), 0) as open,
            coalesce(sum(case when status != 'selesai' and deadline is not null and deadline < ? then 1 else 0 end), 0) as overdue,
            coalesce(sum(case when status = 'selesai' then 1 else 0 end), 0) as done",
            [now()],
        )->first();
        $summary = ['open' => (int) $totals->open, 'overdue' => (int) $totals->overdue, 'done' => (int) $totals->done];

        $paginator = $this->sortList($query, ['title', 'task_date', 'deadline', 'progress'], 'task_date')->paginate($perPage);

        return $this->listResponse($paginator, fn (DailyTask $task) => [
            'id' => $task->id,
            'title' => $task->title,
            'assignee' => $task->assignee?->name,
            'assignee_id' => $task->assignee_id,
            'project' => $task->project?->name,
            'project_id' => $task->project_id,
            'task_date' => $task->task_date?->toDateString(),
            'deadline' => $task->deadline?->toDateTimeString(),
            'priority' => $task->priority->value,
            'priority_label' => $task->priority->label(),
            'status' => $task->status->value,
            'status_label' => $task->status->label(),
            'status_badge' => $task->status->badge(),
            'progress' => $task->progress,
            'overdue' => $task->isOverdue(),
            'priority_badge' => $task->priority->badge(),
            'can_update' => $request->user()->can('updateOwn', $task),
            'can_manage' => $request->user()->can('update', $task),
        ], ['summary' => $summary]);
    }

    public function show(Request $request, DailyTask $task): JsonResponse
    {
        Gate::authorize('view', $task);

        $task->load(['assignee:id,name', 'project', 'notes.user:id,name']);

        $attachments = Attachment::query()
            ->where('attachable_type', DailyTask::class)
            ->where('attachable_id', $task->id)
            ->get();

        return ApiResponse::success('Tugas dimuat.', [
            'task' => [
                'id' => $task->id,
                'title' => $task->title,
                'description' => $task->description,
                'assignee' => $task->assignee?->name,
                'assignee_id' => $task->assignee_id,
                'project' => $task->project?->name,
                'project_id' => $task->project_id,
                'task_date' => $task->task_date?->toDateString(),
                'deadline' => $task->deadline?->toDateTimeString(),
                'priority' => $task->priority->value,
                'status' => $task->status->value,
                'progress' => $task->progress,
                'overdue' => $task->isOverdue(),
                'completed_at' => $task->completed_at?->toDateTimeString(),
                'priority_label' => $task->priority->label(),
                'status_label' => $task->status->label(),
                'can_manage' => $request->user()->can('update', $task),
                'can_update' => $request->user()->can('updateOwn', $task),
            ],
            'notes' => $task->notes->map(fn ($note) => [
                'id' => $note->id,
                'note' => $note->note,
                'user' => $note->user?->name,
                'created_at' => $note->created_at?->toDateTimeString(),
            ])->all(),
            'attachments' => $attachments->map(fn ($attachment) => [
                'id' => $attachment->id,
                'name' => $attachment->original_name,
                'mime' => $attachment->mime,
                'size' => $attachment->size,
                'url' => route('attachments.show', $attachment),
                'can_delete' => $request->user()->can('delete', $attachment),
            ])->all(),
        ]);
    }

    public function store(DailyTaskRequest $request): JsonResponse
    {
        $data = $request->validated();

        $task = DailyTask::query()->create($data + [
            'status' => TaskStatus::BelumDikerjakan->value,
            'progress' => 0,
            'created_by' => $request->user()->id,
        ]);

        $this->logger->log('task.created', $task, ['title' => $task->title], $task->project_id);

        return ApiResponse::success('Tugas dibuat.', ['id' => $task->id], 201);
    }

    public function update(DailyTaskRequest $request, DailyTask $task): JsonResponse
    {
        $data = $request->validated();

        $task->update($data);

        $this->logger->log('task.updated', $task, [], $task->project_id);

        return ApiResponse::success('Tugas diperbarui.');
    }

    public function destroy(Request $request, DailyTask $task): JsonResponse
    {
        Gate::authorize('update', $task);

        $task->delete();
        $this->logger->log('task.deleted', $task, ['title' => $task->title], $task->project_id);

        return ApiResponse::success('Tugas dihapus.');
    }

    public function progress(DailyTaskProgressRequest $request, DailyTask $task): JsonResponse
    {
        $data = $request->validated();

        $status = TaskStatus::from($data['status']);

        if ($task->status === TaskStatus::Selesai && $status !== TaskStatus::Selesai
            && ! $request->user()->can('update', $task)) {
            throw ValidationException::withMessages(['status' => 'Tugas selesai hanya dapat dibuka kembali oleh pemberi tugas.']);
        }

        $progress = match ($status) {
            TaskStatus::Selesai => 100,
            TaskStatus::BelumDikerjakan => 0,
            TaskStatus::Dikerjakan => (int) ($data['progress'] ?? ($task->progress === 100 ? 0 : $task->progress)),
        };

        $task->update([
            'status' => $status->value,
            'progress' => $progress,
            'completed_at' => $status === TaskStatus::Selesai ? ($task->completed_at ?? now()) : null,
        ]);

        $this->logger->log('task.progress', $task, ['status' => $status->value, 'progress' => $progress], $task->project_id);

        return ApiResponse::success('Progres tugas diperbarui.', [
            'status' => $task->status->value,
            'status_label' => $task->status->label(),
            'progress' => $task->progress,
        ]);
    }

    public function note(DailyTaskNoteRequest $request, DailyTask $task): JsonResponse
    {
        $data = $request->validated();

        $note = $task->notes()->create([
            'user_id' => $request->user()->id,
            'note' => $data['note'],
        ]);

        return ApiResponse::success('Catatan ditambahkan.', ['id' => $note->id], 201);
    }

    public function attach(AttachmentRequest $request, DailyTask $task): JsonResponse
    {
        $data = $request->validated();

        $attachment = $this->attachments->store(
            $task,
            $data['file'],
            AttachmentCategory::Dokumentasi,
            $request->user(),
        );

        return ApiResponse::success('Dokumentasi diunggah.', ['id' => $attachment->id], 201);
    }
}
