<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use App\Http\Requests\Concerns\ValidatesMoney;
use App\Models\Project;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ExpenseRequest extends FormRequest
{
    use ValidatesMoney;

    public function authorize(): bool
    {
        $expense = $this->route('expense');

        if ($expense !== null) {
            return $this->user()->can('update', $expense);
        }

        $project = Project::query()->find($this->integer('project_id'));

        return $this->user()->can(Permission::ExpensesManage->value)
            && ($project === null || $project->isVisibleTo($this->user()));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'project_id' => [$this->route('expense') === null ? 'required' : 'sometimes', 'integer', 'exists:projects,id'],
            'expense_date' => ['required', 'date'],
            'amount' => ['required', ...$this->money('0.01')],
            'description' => ['required', 'string', 'max:2000'],
            'file' => ['nullable', ...AttachmentRequest::fileRules()],
            'items' => ['array'],
            'items.*.id' => ['nullable', 'integer'],
            'items.*.order_item_id' => ['nullable', 'integer', 'exists:order_items,id'],
            'items.*.name' => ['required', 'string', 'max:150'],
            'items.*.unit' => ['nullable', 'string', 'max:20'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', ...$this->money()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.min' => 'Nominal nota harus lebih dari 0.',
            ...AttachmentRequest::fileMessages(),
        ];
    }
}
