<?php

namespace App\Services;

use App\Enums\AttachmentCategory;
use App\Models\FinancialTransaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pemasukan dan pengeluaran umum. Pemasukan tetap boleh dicatat pada proyek terkunci (AC-PROJECT-004).
 */
class FinancialTransactionService
{
    public function __construct(
        private DocumentNumberService $numbers,
        private AttachmentService $attachments,
        private ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function record(array $data, User $user): FinancialTransaction
    {
        return DB::transaction(function () use ($data, $user): FinancialTransaction {
            $transaction = FinancialTransaction::query()->create($this->fields($data) + [
                'code' => $this->numbers->next('FIN'),
                'created_by' => $user->id,
            ]);
            $this->attach($transaction, $data, $user);
            $this->logger->log('finance.created', $transaction, ['code' => $transaction->code, 'amount' => $transaction->amount]);

            return $transaction;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(FinancialTransaction $transaction, array $data, User $user): void
    {
        DB::transaction(function () use ($transaction, $data, $user): void {
            $transaction = $this->lockActive($transaction);
            $transaction->update($this->fields($data));
            $this->attach($transaction, $data, $user);
            $this->logger->log('finance.updated', $transaction, $transaction->getChanges());
        });
    }

    public function void(FinancialTransaction $transaction, string $reason, User $user): void
    {
        DB::transaction(function () use ($transaction, $reason, $user): void {
            $transaction = $this->lockActive($transaction);
            $transaction->update(['voided_at' => now(), 'voided_by' => $user->id, 'void_reason' => $reason]);
            $this->logger->log('finance.voided', $transaction, ['code' => $transaction->code, 'reason' => $reason]);
        });
    }

    private function lockActive(FinancialTransaction $transaction): FinancialTransaction
    {
        $locked = FinancialTransaction::query()->lockForUpdate()->findOrFail($transaction->id);

        if ($locked->isVoided()) {
            throw ValidationException::withMessages(['transaction' => 'Transaksi sudah dibatalkan.']);
        }

        return $locked;
    }

    /**
     * Proyek dan pesanan yang tidak dikirim berarti dikosongkan.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function fields(array $data): array
    {
        return [
            'type' => $data['type'],
            'category_id' => $data['category_id'],
            'project_id' => $data['project_id'] ?? null,
            'order_id' => $data['order_id'] ?? null,
            'transaction_date' => $data['transaction_date'],
            'amount' => $data['amount'],
            'description' => $data['description'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function attach(FinancialTransaction $transaction, array $data, User $user): void
    {
        if (isset($data['file'])) {
            $this->attachments->store($transaction, $data['file'], AttachmentCategory::Nota, $user);
        }
    }
}
