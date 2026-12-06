<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ReturnUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(Permission::ReturnsManage->value)
            && $this->user()->can('manage', $this->route('return'));
    }

    /**
     * Barang, qty, kondisi, dan penyelesaian memengaruhi stok sehingga tidak dapat diubah.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'return_date' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }
}
