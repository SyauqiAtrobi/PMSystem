<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ProfileUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('telegram_username')) {
            $telegram = trim((string) $this->input('telegram_username'));
            $this->merge(['telegram_username' => $telegram === '' ? null : ltrim($telegram, '@')]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:25'],
            'telegram_username' => ['nullable', 'string', 'max:100', 'regex:/^[a-zA-Z0-9_]+$/'],
        ];
    }
}
