<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use App\Enums\RefundKind;
use App\Http\Requests\Concerns\ValidatesMoney;
use App\Models\Project;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RefundRequest extends FormRequest
{
    use ValidatesMoney;

    public function authorize(): bool
    {
        $project = Project::query()->find($this->integer('project_id'));

        return $this->user()->can(Permission::RefundsManage->value)
            && ($project === null || $project->isVisibleTo($this->user()));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'return_id' => [
                'nullable', 'integer',
                Rule::exists('returns', 'id')->where('project_id', (int) $this->input('project_id')),
            ],
            'order_id' => [
                'nullable', 'integer',
                Rule::exists('orders', 'id')->where('project_id', (int) $this->input('project_id')),
            ],
            'kind' => ['required', Rule::enum(RefundKind::class)],
            'amount' => ['required', ...$this->money('0.01')],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'order_id.exists' => 'Pesanan bukan milik proyek ini.',
            'return_id.exists' => 'Retur bukan milik proyek ini.',
        ];
    }
}
