<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return match ($this->route()->getName()) {
            'orders.cancel' => $user->can('cancel', $this->route('order')),
            'orders.reopen' => $user->can('reopen', $this->route('order')),
            'projects.cancel' => $user->can('cancel', $this->route('project')),
            'projects.reopen' => $user->can('reopen', $this->route('project')),
            'expenses.void' => $user->can('void', $this->route('expense')),
            'financial-transactions.void' => $user->can('update', $this->route('transaction')),
            'losses.reject', 'losses.void' => $user->can('manage', $this->route('loss')),
            'returns.cancel' => $user->can('manage', $this->route('return')),
            'goods-receipts.void' => $user->can(Permission::ReceiptsRecord->value)
                && $this->route('receipt')->expenseItem->expense->project->isVisibleTo($user),
            default => false,
        };
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Alasan wajib diisi.',
        ];
    }
}
