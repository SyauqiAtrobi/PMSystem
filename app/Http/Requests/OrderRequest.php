<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use App\Http\Requests\Concerns\ValidatesMoney;
use App\Support\PhoneNumber;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OrderRequest extends FormRequest
{
    use ValidatesMoney;

    public function authorize(): bool
    {
        $order = $this->route('order');

        return $order === null
            ? $this->user()->can(Permission::OrdersManage->value)
            : $this->user()->can('update', $order);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $order = $this->route('order');
        $presence = $order === null ? 'required' : 'sometimes';

        return [
            'project_id' => [$presence, 'integer', 'exists:projects,id'],
            'code' => ['nullable', 'string', 'max:30', Rule::unique('orders', 'code')->ignore($order)],
            'invoice_code' => ['nullable', 'string', 'max:50', Rule::unique('orders', 'invoice_code')->ignore($order)],
            'company_name' => ['required', 'string', 'max:150'],
            'pic_name' => ['required', 'string', 'max:100'],
            'phone' => [
                'bail', 'required', 'string', 'max:25',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! PhoneNumber::isValid($value)) {
                        $fail('Nomor telepon tidak valid. Contoh: 081234567890.');
                    }
                },
            ],
            'shipping_address' => ['required', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_self_pickup' => ['nullable', 'boolean'],
            'invoice_sent' => ['nullable', 'boolean'],
            'items' => [$presence, 'array', 'min:1'],
            'items.*.id' => ['nullable', 'integer'],
            'items.*.name' => ['required', 'string', 'max:150'],
            'items.*.unit' => ['nullable', 'string', 'max:20'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', ...$this->money()],
            'items.*.tracks_stock' => ['nullable', 'boolean'],
            'items.*.notes' => ['nullable', 'string', 'max:1000'],
            'items.*.source' => ['nullable', Rule::in(['manual', 'stok'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.unique' => 'Kode pesanan sudah dipakai.',
            'invoice_code.unique' => 'Kode invoice sudah dipakai.',
            'items.required' => 'Pesanan minimal memiliki satu item.',
            'items.*.qty.min' => 'Qty item minimal 1.',
            'phone.required' => 'Nomor telepon wajib diisi.',
        ];
    }
}
