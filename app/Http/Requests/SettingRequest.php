<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(Permission::SettingsManage->value);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'stock_reserve' => ['present', 'nullable', 'integer', 'min:0', 'max:100'],
            'upload_limit_mb' => ['present', 'nullable', 'integer', 'min:1', 'max:20'],
            'app_name' => ['present', 'nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $unknown = array_diff(array_keys($this->except(['_token', '_method'])), array_keys($this->rules()));

                if ($unknown !== []) {
                    $validator->errors()->add('key', 'Pengaturan tidak dikenal: '.implode(', ', $unknown));
                }
            },
        ];
    }
}
