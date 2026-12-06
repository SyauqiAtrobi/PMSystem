<?php

namespace App\Http\Requests;

use App\Enums\TaskStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DailyTaskProgressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('updateOwn', $this->route('task'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(TaskStatus::class)],
            'progress' => [
                'nullable', 'integer', 'min:0', 'max:100',
                Rule::when($this->input('status') === TaskStatus::Dikerjakan->value, 'max:99'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'progress.max' => $this->input('status') === TaskStatus::Dikerjakan->value
                ? 'Progres 100% hanya untuk status Selesai.'
                : 'Progres maksimal 100.',
        ];
    }
}
