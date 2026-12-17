<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use App\Http\Requests\Concerns\ValidatesMoney;
use App\Support\PhoneNumber;
use App\Support\Qty;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OrderRequest extends FormRequest
{
    use ValidatesMoney;

    protected function prepareForValidation(): void
    {
        $merge = [];

        foreach (['package_qty', 'tax_percent'] as $field) {
            if ($this->has($field)) {
                $merge[$field] = Qty::parse($this->input($field));
            }
        }

        if ($this->has('items') && is_array($this->input('items'))) {
            $items = [];

            foreach ($this->input('items') as $key => $item) {
                if (is_array($item)) {
                    if (array_key_exists('qty', $item)) {
                        $item['qty'] = Qty::parse($item['qty']);
                    }

                    if (array_key_exists('unit_price', $item) && trim((string) $item['unit_price']) === '') {
                        $item['unit_price'] = null;
                    }
                }

                $items[$key] = $item;
            }

            $merge['items'] = $items;
        }

        foreach (['package_price', 'shipping_cost'] as $moneyField) {
            if ($this->has($moneyField) && trim((string) $this->input($moneyField)) === '') {
                $merge[$moneyField] = null;
            }
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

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
            'physical_invoice_required' => ['nullable', 'boolean'],
            'physical_invoice_sent' => ['nullable', 'boolean'],
            'courier_option' => ['nullable', 'string', 'max:100'],
            'issue_bupot' => ['nullable', 'boolean'],
            'package_price' => ['nullable', ...$this->money()],
            'package_qty' => ['nullable', 'numeric', 'gt:0', 'max:99999999'],
            'shipping_cost' => ['nullable', ...$this->money()],
            'tax_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'payment_terms' => ['nullable', 'string', 'max:100'],
            'items' => [$presence, 'array', 'min:1'],
            'items.*.id' => ['nullable', 'integer'],
            'items.*.name' => ['required', 'string', 'max:150'],
            'items.*.unit' => ['nullable', 'string', 'max:20'],
            'items.*.qty' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'items.*.unit_price' => ['nullable', ...$this->money()],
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
            'items.*.qty.gt' => 'Qty item harus lebih dari 0.',
            'phone.required' => 'Nomor telepon wajib diisi.',
        ];
    }
}
