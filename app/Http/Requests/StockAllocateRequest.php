<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use App\Support\Qty;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StockAllocateRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('qty')) {
            $this->merge(['qty' => Qty::parse($this->input('qty'))]);
        }
    }

    public function authorize(): bool
    {
        return $this->user()->can(Permission::StockManage->value);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'order_item_id' => ['required_without:return_id', 'integer', 'exists:order_items,id'],
            'return_id' => ['nullable', 'integer', 'exists:returns,id'],
            'stock_lot_id' => ['required', 'integer', 'exists:stock_lots,id'],
            'qty' => ['required', 'numeric', 'gt:0', 'max:99999999'],
        ];
    }
}
