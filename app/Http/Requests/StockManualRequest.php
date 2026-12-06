<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use App\Http\Requests\Concerns\ValidatesMoney;
use App\Models\Project;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StockManualRequest extends FormRequest
{
    use ValidatesMoney;

    public function authorize(): bool
    {
        $project = Project::query()->find($this->integer('project_id'));

        return $this->user()->can(Permission::StockAdjust->value)
            && ($project === null || $project->isVisibleTo($this->user()));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'name' => ['required', 'string', 'max:150'],
            'unit' => ['required', 'string', 'max:20'],
            'qty' => ['required', 'integer', 'min:1'],
            'unit_cost' => ['required', ...$this->money()],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
