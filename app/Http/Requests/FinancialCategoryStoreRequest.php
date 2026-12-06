<?php

namespace App\Http\Requests;

use App\Enums\FinancialType;
use App\Enums\Permission;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FinancialCategoryStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(Permission::FinanceManage->value);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('financial_categories', 'name')->where('type', $this->input('type')),
            ],
            'type' => ['required', Rule::enum(FinancialType::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => 'Kategori dengan nama dan jenis ini sudah ada.',
        ];
    }
}
