<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use App\Http\Requests\Concerns\ValidatesMoney;
use App\Models\Project;
use App\Support\Qty;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StockManualRequest extends FormRequest
{
    use ValidatesMoney;

    protected function prepareForValidation(): void
    {
        $merge = [];

        if ($this->has('qty')) {
            $merge['qty'] = Qty::parse($this->input('qty'));
        }

        if ($this->has('unit_cost') && trim((string) $this->input('unit_cost')) === '') {
            $merge['unit_cost'] = null;
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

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
            'sku' => ['nullable', 'string', 'max:60'],
            'category' => ['nullable', 'string', 'max:80'],
            'unit' => ['required', 'string', 'max:20'],
            'qty' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'unit_cost' => ['nullable', ...$this->money()],
            'notes' => ['nullable', 'string', 'max:500'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
