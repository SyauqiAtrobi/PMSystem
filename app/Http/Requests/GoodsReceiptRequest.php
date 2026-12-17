<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use App\Models\ExpenseItem;
use App\Support\Qty;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class GoodsReceiptRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('qty')) {
            $this->merge(['qty' => Qty::parse($this->input('qty'))]);
        }
    }

    public function authorize(): bool
    {
        if (! $this->user()->can(Permission::ReceiptsRecord->value)) {
            return false;
        }

        $receipt = $this->route('receipt');
        $item = $receipt !== null ? $receipt->expenseItem : ExpenseItem::query()->with(['project', 'expense.project'])->find($this->integer('expense_item_id'));
        $project = $item?->resolvedProject();

        return $project === null || $project->isVisibleTo($this->user());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $isUpdate = $this->route('receipt') !== null;

        return [
            'expense_item_id' => [$isUpdate ? 'sometimes' : 'required', 'integer', 'exists:expense_items,id'],
            'return_id' => ['nullable', 'integer', 'exists:returns,id'],
            'qty' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'received_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
