<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use App\Models\ExpenseItem;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class GoodsReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        if (! $this->user()->can(Permission::ReceiptsRecord->value)) {
            return false;
        }

        $project = ExpenseItem::query()->find($this->integer('expense_item_id'))?->expense->project;

        return $project === null || $project->isVisibleTo($this->user());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'expense_item_id' => ['required', 'integer', 'exists:expense_items,id'],
            'return_id' => ['nullable', 'integer', 'exists:returns,id'],
            'qty' => ['required', 'integer', 'min:1'],
            'received_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
