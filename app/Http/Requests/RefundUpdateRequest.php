<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use App\Http\Requests\Concerns\ValidatesMoney;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class RefundUpdateRequest extends FormRequest
{
    use ValidatesMoney;

    public function authorize(): bool
    {
        return $this->user()->can('manage', $this->route('refund'));
    }

    /**
     * Nominal hanya dapat diubah oleh pengguna yang boleh melihat nominal.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $canSeeAmounts = $this->user()->hasPermission(Permission::AmountsView);

        return [
            'amount' => [$canSeeAmounts ? 'required' : 'prohibited', ...$this->money('0.01')],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
