<?php

namespace App\Http\Requests;

use App\Enums\ExpenseCategory;
use App\Enums\Permission;
use App\Http\Requests\Concerns\ValidatesMoney;
use App\Models\Project;
use App\Support\Qty;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExpenseRequest extends FormRequest
{
    use ValidatesMoney;

    protected function prepareForValidation(): void
    {
        $merge = [];

        if ($this->has('project_id') && trim((string) $this->input('project_id')) === '') {
            $merge['project_id'] = null;
        }

        foreach (['amount', 'shipping_cost', 'discount_amount'] as $moneyField) {
            if ($this->has($moneyField) && trim((string) $this->input($moneyField)) === '') {
                $merge[$moneyField] = null;
            }
        }

        if ($this->has('dp_percentage')) {
            $merge['dp_percentage'] = Qty::parse($this->input('dp_percentage'));
        }

        if ($this->has('items') && is_array($this->input('items'))) {
            $items = [];

            foreach ($this->input('items') as $key => $item) {
                if (is_array($item)) {
                    if (array_key_exists('qty', $item)) {
                        $item['qty'] = Qty::parse($item['qty']);
                    }

                    if (array_key_exists('project_id', $item) && trim((string) $item['project_id']) === '') {
                        $item['project_id'] = null;
                    }
                }

                $items[$key] = $item;
            }

            $merge['items'] = $items;
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    public function authorize(): bool
    {
        $expense = $this->route('expense');

        if ($expense !== null) {
            return $this->user()->can('update', $expense);
        }

        $project = $this->filled('project_id') ? Project::query()->find($this->integer('project_id')) : null;

        return $this->user()->can(Permission::ExpensesManage->value)
            && ($project === null || $project->isVisibleTo($this->user()));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $category = ExpenseCategory::tryFrom((string) $this->input('category', ExpenseCategory::Proyek->value)) ?? ExpenseCategory::Proyek;
        $isCreate = $this->route('expense') === null;
        $hasItems = is_array($this->input('items')) && collect($this->input('items'))->contains(fn ($row) => is_array($row) && trim((string) ($row['name'] ?? '')) !== '');

        return [
            'category' => ['nullable', Rule::enum(ExpenseCategory::class)],
            'project_id' => [
                Rule::requiredIf($isCreate && $category->requiresProject()),
                'nullable',
                'integer',
                'exists:projects,id',
            ],
            'expense_date' => ['required', 'date'],
            'amount' => [
                Rule::requiredIf(! $hasItems && (float) ($this->input('shipping_cost') ?? 0) <= 0),
                'nullable',
                ...$this->money('0.01'),
            ],
            'shipping_cost' => ['nullable', ...$this->money()],
            'discount_amount' => ['nullable', ...$this->money()],
            'dp_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'description' => ['required', 'string', 'max:2000'],
            'file' => ['nullable', ...AttachmentRequest::fileRules()],
            'items' => ['array'],
            'items.*.id' => ['nullable', 'integer'],
            'items.*.project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'items.*.order_item_id' => ['nullable', 'integer', 'exists:order_items,id'],
            'items.*.name' => ['required', 'string', 'max:150'],
            'items.*.unit' => ['nullable', 'string', 'max:20'],
            'items.*.qty' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'items.*.unit_price' => ['required', ...$this->money()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.min' => 'Nominal nota harus lebih dari 0.',
            'amount.required' => 'Isi rincian barang, ongkir, atau nominal pengeluaran.',
            'items.*.qty.gt' => 'Qty barang harus lebih dari 0.',
            'project_id.required' => 'Pilih proyek untuk kategori pengeluaran ini.',
            ...AttachmentRequest::fileMessages(),
        ];
    }
}
