<?php

namespace App\Http\Requests;

use App\Enums\AttachmentCategory;
use App\Models\Setting;
use App\Services\AttachmentService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AttachmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return match ($this->route()->getName()) {
            'orders.attachments.store' => $user->can('attach', $this->route('order')),
            'expenses.attachments.store' => $user->can('update', $this->route('expense')),
            'returns.attachments.store' => $user->can('manage', $this->route('return')),
            'damage-reports.attachments.store' => $user->can('attach', $this->route('loss')),
            'daily-tasks.attachments' => $user->can('updateOwn', $this->route('task')),
            default => false,
        };
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'file' => ['required_without:files', 'nullable', ...self::fileRules()],
            'files' => ['required_without:file', 'nullable', 'array', 'min:1', 'max:20'],
            'files.*' => self::fileRules(),
            'category' => ['nullable', Rule::enum(AttachmentCategory::class)],
            'label' => [
                Rule::requiredIf(fn () => $this->input('category') === AttachmentCategory::Lainnya->value && $this->routeIs('orders.attachments.store')),
                'nullable',
                'string',
                'max:100',
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function fileRules(): array
    {
        return [
            'file',
            'mimetypes:'.implode(',', array_keys(AttachmentService::ALLOWED_MIME)),
            'max:'.(Setting::uploadLimitMb() * 1024),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function fileMessages(): array
    {
        $limit = Setting::uploadLimitMb();

        return [
            'file.mimetypes' => 'Jenis file tidak diizinkan. Gunakan JPG, PNG, WebP, atau PDF.',
            'file.max' => 'Ukuran file melebihi batas '.$limit.' MB.',
            'file.uploaded' => 'File gagal diunggah atau melebihi batas server.',
            'files.*.mimetypes' => 'Jenis file tidak diizinkan. Gunakan JPG, PNG, WebP, atau PDF.',
            'files.*.max' => 'Ukuran file melebihi batas '.$limit.' MB.',
            'files.*.uploaded' => 'File gagal diunggah atau melebihi batas server.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [...self::fileMessages(), 'label.required' => 'Tulis nama dokumen untuk jenis Lainnya.'];
    }
}
