<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use App\Enums\ReturnCondition;
use App\Enums\ReturnResolution;
use App\Enums\ReturnType;
use App\Http\Requests\Concerns\ValidatesMoney;
use App\Support\Qty;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReturnRequest extends FormRequest
{
    use ValidatesMoney;

    protected function prepareForValidation(): void
    {
        if ($this->has('qty')) {
            $this->merge(['qty' => Qty::parse($this->input('qty'))]);
        }
    }

    public function authorize(): bool
    {
        return $this->user()->can(Permission::ReturnsManage->value);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'type' => ['required', Rule::enum(ReturnType::class)],
            'qty' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'resolution' => ['required', Rule::enum(ReturnResolution::class)],
            'credit_amount' => ['nullable', ...$this->money()],
            'reason' => ['required', 'string', 'max:1000'],
            'return_date' => ['required', 'date'],
        ];

        if ($this->input('type') === ReturnType::Supplier->value) {
            return $rules + [
                'expense_item_id' => ['required', 'integer', 'exists:expense_items,id'],
                'is_undelivered' => ['nullable', 'boolean'],
            ];
        }

        return $rules + [
            'order_item_id' => ['required', 'integer', 'exists:order_items,id'],
            'condition' => ['required', Rule::enum(ReturnCondition::class)],
        ];
    }
}
