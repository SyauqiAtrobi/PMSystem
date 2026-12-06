<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use App\Models\Complaint;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ComplaintStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('view', $this->route('project'))
            && $this->user()->can(Permission::ComplaintsManage->value);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'order_id' => [
                'nullable', 'integer',
                Rule::exists('orders', 'id')->where('project_id', $this->route('project')->id),
            ],
            'complaint_date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:2000'],
            'status' => ['nullable', Rule::in(Complaint::STATUSES)],
            'resolution' => ['nullable', 'required_if:status,selesai', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'description.required' => 'Isi komplain wajib diisi.',
            'order_id.exists' => 'Pesanan harus berasal dari proyek yang sama.',
            'resolution.required_if' => 'Penyelesaian wajib diisi saat status Selesai.',
        ];
    }
}
