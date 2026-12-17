<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesMoney;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class OrderDeliveryRequest extends FormRequest
{
    use ValidatesMoney;

    public function authorize(): bool
    {
        $order = $this->route('order');

        return $order !== null && ($this->user()->can('update', $order) || $this->user()->can('progress', $order));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'courier_name' => ['required', 'string', 'max:100'],
            'tracking_number' => ['nullable', 'string', 'max:255'],
            'shipped_date' => ['nullable', 'date'],
            'customer_shipping_cost' => ['nullable', ...$this->money()],
            'actual_shipping_cost' => ['nullable', ...$this->money()],
            'notes' => ['nullable', 'string', 'max:1000'],
            'file' => ['nullable', ...AttachmentRequest::fileRules()],
            'files' => ['nullable', 'array', 'max:10'],
            'files.*' => AttachmentRequest::fileRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return AttachmentRequest::fileMessages();
    }
}
