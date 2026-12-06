<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use App\Enums\ProjectStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        $project = $this->route('project');

        return $project === null
            ? $this->user()->can(Permission::ProjectsManage->value)
            : $this->user()->can('update', $project);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'pic_id' => ['required', 'exists:users,id'],
            'start_date' => ['required', 'date'],
            'target_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'status' => ['nullable', Rule::in(array_map(fn (ProjectStatus $status) => $status->value, ProjectStatus::selectable()))],
            'notes' => ['nullable', 'string', 'max:2000'],
            'members' => ['array'],
            'members.*' => ['integer', 'exists:users,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'target_date.after_or_equal' => 'Target selesai tidak boleh sebelum tanggal mulai.',
        ];
    }
}
