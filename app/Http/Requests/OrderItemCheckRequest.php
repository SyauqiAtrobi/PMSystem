<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class OrderItemCheckRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('progress', $this->route('item')->order);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'checked' => ['required', 'boolean'],
        ];
    }
}
