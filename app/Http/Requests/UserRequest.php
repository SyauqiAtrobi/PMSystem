<?php

namespace App\Http\Requests;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->route('user') === null
            ? $this->user()->can('create', User::class)
            : $this->user()->can('update', $this->route('user'));
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('email') && trim((string) $this->input('email')) === '') {
            $this->merge(['email' => null]);
        }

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
        $user = $this->route('user');

        $rules = [
            'name' => ['required', 'string', 'max:150'],
            'username' => [
                'required', 'string', 'max:50', 'lowercase',
                'regex:/^[a-z0-9._-]+$/',
                Rule::unique('users', 'username')->ignore($user),
            ],
            'email' => ['nullable', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user)],
            'phone' => ['nullable', 'string', 'max:25'],
            'telegram_username' => ['nullable', 'string', 'max:100', 'regex:/^[a-zA-Z0-9_]+$/'],
            'role_id' => [
                'required',
                Rule::exists('roles', 'id')->when(
                    ! $this->user()->isSuperAdmin(),
                    fn ($role) => $role->whereNot('name', RoleName::SuperAdmin->value),
                ),
            ],
        ];

        if ($user === null) {
            $rules['password'] = ['required', 'string', 'min:8'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'username.regex' => 'Username hanya huruf kecil, angka, titik, garis bawah, dan strip, tanpa @.',
            'username.lowercase' => 'Username harus huruf kecil.',
            'telegram_username.regex' => 'Akun Telegram hanya boleh berisi huruf, angka, dan garis bawah.',
        ];
    }
}
