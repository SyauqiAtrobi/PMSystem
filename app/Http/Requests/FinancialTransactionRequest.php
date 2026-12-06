<?php

namespace App\Http\Requests;

use App\Enums\FinancialType;
use App\Enums\Permission;
use App\Http\Requests\Concerns\ValidatesMoney;
use App\Models\Project;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FinancialTransactionRequest extends FormRequest
{
    use ValidatesMoney;

    public function authorize(): bool
    {
        $transaction = $this->route('transaction');

        return $transaction === null
            ? $this->user()->can(Permission::FinanceManage->value)
            : $this->user()->can('update', $transaction);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(FinancialType::class)],
            'category_id' => [
                'required', 'integer',
                Rule::exists('financial_categories', 'id')->where('type', $this->input('type'))
                    ->where(fn (Builder $query) => $query->where(fn (Builder $category) => $category
                        ->where('is_active', true)
                        ->orWhere('id', $this->route('transaction')?->category_id))),
            ],
            'project_id' => [
                'bail', 'nullable', 'prohibited_if:type,'.FinancialType::Keluar->value, 'integer',
                Rule::exists('projects', 'id'),
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (Project::query()->visibleTo($this->user())->whereKey($value)->doesntExist()) {
                        $fail('Proyek tidak dapat dipilih.');
                    }
                },
            ],
            'order_id' => [
                'nullable', 'prohibited_if:type,'.FinancialType::Keluar->value, 'integer',
                Rule::exists('orders', 'id')->where('project_id', $this->input('project_id')),
            ],
            'transaction_date' => ['required', 'date'],
            'amount' => ['required', ...$this->money('0.01')],
            'description' => ['required', 'string', 'max:2000'],
            'file' => ['nullable', ...AttachmentRequest::fileRules()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'category_id.exists' => 'Kategori tidak aktif atau tidak sesuai dengan jenis transaksi.',
            'project_id.prohibited_if' => 'Pengeluaran proyek dicatat lewat modul Pengeluaran.',
            'order_id.prohibited_if' => 'Pesanan hanya untuk pemasukan.',
            'order_id.exists' => 'Pesanan tidak sesuai dengan proyek.',
            ...AttachmentRequest::fileMessages(),
        ];
    }
}
