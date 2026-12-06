<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesMoney;
use App\Models\LossRecord;
use App\Models\Project;
use App\Models\StockLot;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class LossReportRequest extends FormRequest
{
    use ValidatesMoney;

    public function authorize(): bool
    {
        if (! $this->user()->can('create', LossRecord::class)) {
            return false;
        }

        $projects = [
            $this->route('project'),
            Project::query()->find($this->integer('project_id')),
            StockLot::query()->find($this->integer('stock_lot_id'))?->project,
        ];

        return collect($projects)->filter()->every(fn (Project $project): bool => $project->isVisibleTo($this->user()));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'stock_lot_id' => ['nullable', 'integer', 'exists:stock_lots,id'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'item_name' => ['nullable', 'required_without:stock_lot_id', 'string', 'max:150'],
            'qty' => ['required', 'integer', 'min:1'],
            'amount' => ['nullable', ...$this->money()],
            'incident_date' => ['required', 'date'],
            'cause' => ['nullable', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:2000'],
            'verify' => ['nullable', 'boolean'],
            'file' => ['nullable', ...AttachmentRequest::fileRules()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return AttachmentRequest::fileMessages() + [
            'item_name.required_without' => 'Nama barang wajib diisi untuk barang di luar stok.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $project = $this->route('project');

                if ($project === null || ! $this->filled('stock_lot_id') || $validator->errors()->has('stock_lot_id')) {
                    return;
                }

                $belongs = StockLot::query()
                    ->whereKey($this->input('stock_lot_id'))
                    ->where(fn ($builder) => $builder->whereNull('project_id')->orWhere('project_id', $project->id))
                    ->exists();

                if (! $belongs) {
                    $validator->errors()->add('stock_lot_id', 'Lot stok bukan milik proyek ini.');
                }
            },
        ];
    }
}
