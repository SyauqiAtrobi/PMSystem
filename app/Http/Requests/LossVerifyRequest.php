<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use App\Http\Requests\Concerns\ValidatesMoney;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class LossVerifyRequest extends FormRequest
{
    use ValidatesMoney;

    public function authorize(): bool
    {
        return $this->user()->can('manage', $this->route('loss'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'amount' => ['nullable', ...$this->money('0.01')],
        ];
    }

    /**
     * Nominal hanya dapat diisi oleh pemilik izin melihat nominal.
     */
    public function amount(): ?float
    {
        return $this->filled('amount') && $this->user()->hasPermission(Permission::AmountsView)
            ? (float) $this->validated('amount')
            : null;
    }
}
