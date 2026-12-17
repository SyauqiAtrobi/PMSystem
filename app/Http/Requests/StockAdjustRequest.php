<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use App\Models\StockLot;
use App\Support\Qty;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StockAdjustRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('delta')) {
            $this->merge(['delta' => Qty::parse($this->input('delta'))]);
        }
    }

    public function authorize(): bool
    {
        $lot = StockLot::query()->find($this->integer('stock_lot_id'));

        return $this->user()->can(Permission::StockAdjust->value)
            && ($lot === null || $lot->isVisibleTo($this->user()));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'stock_lot_id' => ['required', 'integer', 'exists:stock_lots,id'],
            'delta' => ['required', 'numeric'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
