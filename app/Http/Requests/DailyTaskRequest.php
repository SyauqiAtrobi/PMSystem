<?php

namespace App\Http\Requests;

use App\Enums\TaskPriority;
use App\Models\DailyTask;
use App\Models\Project;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class DailyTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        $task = $this->route('task');

        return $task === null
            ? $this->user()->can('create', DailyTask::class)
            : $this->user()->can('update', $task);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'assignee_id' => ['required', 'integer', 'exists:users,id'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'task_date' => ['required', 'date'],
            'deadline' => ['nullable', 'date', 'after_or_equal:task_date'],
            'priority' => ['required', Rule::enum(TaskPriority::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'deadline.after_or_equal' => 'Deadline tidak boleh sebelum tanggal tugas.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['assignee_id', 'project_id'])) {
                    return;
                }

                $assignee = User::query()->findOrFail($this->input('assignee_id'));

                if (! $assignee->is_active) {
                    $validator->errors()->add('assignee_id', 'Penanggung jawab tidak aktif.');

                    return;
                }

                $project = $this->filled('project_id') ? Project::query()->findOrFail($this->input('project_id')) : null;

                if ($project !== null && ! $project->isVisibleTo($this->user())) {
                    $validator->errors()->add('project_id', 'Proyek tidak dapat dipilih.');

                    return;
                }

                if ($project !== null
                    && $project->pic_id !== $assignee->id
                    && ! $project->members()->whereKey($assignee->id)->exists()) {
                    $validator->errors()->add('assignee_id', 'Penanggung jawab bukan anggota proyek ini.');
                }
            },
        ];
    }
}
