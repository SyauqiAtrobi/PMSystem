<?php

namespace App\Services;

use App\Enums\LossStatus;
use App\Enums\LossType;
use App\Models\LossRecord;
use App\Models\Project;
use App\Models\StockLot;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class LossService
{
    public function __construct(
        private StockService $stock,
        private DocumentNumberService $numbers,
        private ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function report(array $data, User $user, bool $withAmount): LossRecord
    {
        $lot = isset($data['stock_lot_id']) && $data['stock_lot_id'] !== ''
            ? StockLot::query()->find($data['stock_lot_id'])
            : null;

        $qty = (int) ($data['qty'] ?? 0);

        if ($qty <= 0) {
            throw ValidationException::withMessages(['qty' => 'Qty harus lebih dari 0.']);
        }

        if ($lot !== null && $qty > $lot->qty_on_hand) {
            throw ValidationException::withMessages(['qty' => 'Qty melebihi stok fisik ('.$lot->qty_on_hand.').']);
        }

        if ($lot !== null) {
            $amount = round($qty * (float) $lot->unit_cost, 2);
            $projectId = $lot->project_id ?? ($data['project_id'] ?? null);
            $itemName = $lot->name;
        } else {
            // Tanpa izin nominal, nilainya diisi Admin saat verifikasi.
            $amount = $withAmount ? (float) ($data['amount'] ?? 0) : 0.0;
            $projectId = $data['project_id'] ?? null;
            $itemName = $data['item_name'] ?? 'Barang di luar stok';
        }

        return Project::writable($projectId, function () use ($data, $user, $lot, $qty, $amount, $projectId, $itemName) {
            $loss = LossRecord::query()->create([
                'code' => $this->numbers->next('KRG'),
                'type' => LossType::Kerusakan,
                'project_id' => $projectId,
                'stock_lot_id' => $lot?->id,
                'item_name' => $itemName,
                'qty' => $qty,
                'amount' => $amount,
                'incident_date' => $data['incident_date'] ?? now()->toDateString(),
                'cause' => $data['cause'] ?? null,
                'description' => $data['description'],
                'status' => LossStatus::Dilaporkan,
                'reported_by' => $user->id,
            ]);

            $this->logger->log('loss.reported', $loss, ['amount' => $amount], $projectId);

            return $loss;
        });
    }

    /**
     * @param  float|null  $amount  Nominal kerugian barang di luar stok; diabaikan bila barang berasal dari lot.
     */
    public function verify(LossRecord $loss, User $user, ?float $amount = null): LossRecord
    {
        return Project::writable($loss->project_id, function () use ($loss, $user, $amount) {
            $loss = LossRecord::query()->lockForUpdate()->findOrFail($loss->id);

            if ($loss->voided_at !== null) {
                throw ValidationException::withMessages(['loss' => 'Kerugian sudah dibatalkan.']);
            }

            if ($loss->status === LossStatus::Diverifikasi) {
                throw ValidationException::withMessages(['loss' => 'Kerugian sudah diverifikasi.']);
            }

            if ($loss->status === LossStatus::Ditolak) {
                throw ValidationException::withMessages(['loss' => 'Kerugian sudah ditolak.']);
            }

            if ($loss->stock_lot_id !== null) {
                $this->stock->confirmDamage($loss, $user);
            } else {
                $loss->amount = $amount ?? $loss->amount;

                if ((float) $loss->amount <= 0) {
                    throw ValidationException::withMessages(['amount' => 'Isi nominal kerugian barang di luar stok sebelum verifikasi.']);
                }
            }

            $loss->status = LossStatus::Diverifikasi;
            $loss->verified_by = $user->id;
            $loss->verified_at = now();
            $loss->save();

            $this->logger->log('loss.verified', $loss, [], $loss->project_id);

            return $loss;
        });
    }

    public function reject(LossRecord $loss, string $reason, User $user): LossRecord
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Alasan penolakan wajib diisi.']);
        }

        return Project::writable($loss->project_id, function () use ($loss, $reason, $user) {
            $loss = LossRecord::query()->lockForUpdate()->findOrFail($loss->id);

            if ($loss->status !== LossStatus::Dilaporkan) {
                throw ValidationException::withMessages(['loss' => 'Hanya laporan berstatus Dilaporkan yang dapat ditolak.']);
            }

            $loss->status = LossStatus::Ditolak;
            $loss->void_reason = $reason;
            $loss->verified_by = $user->id;
            $loss->verified_at = now();
            $loss->save();

            $this->logger->log('loss.rejected', $loss, ['reason' => $reason], $loss->project_id);

            return $loss;
        });
    }

    public function void(LossRecord $loss, string $reason, User $user): LossRecord
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Alasan wajib diisi.']);
        }

        return Project::writable($loss->project_id, function () use ($loss, $reason, $user) {
            $loss = LossRecord::query()->lockForUpdate()->findOrFail($loss->id);

            if ($loss->voided_at !== null) {
                throw ValidationException::withMessages(['loss' => 'Kerugian sudah dibatalkan.']);
            }

            if ($loss->status === LossStatus::Ditolak) {
                throw ValidationException::withMessages(['loss' => 'Kerugian sudah ditolak.']);
            }

            if ($loss->isAutomatic()) {
                throw ValidationException::withMessages([
                    'loss' => 'Kerugian ini dibuat otomatis. Koreksi lewat retur, refund, atau penyesuaian stok sumbernya.',
                ]);
            }

            if ($loss->status === LossStatus::Diverifikasi) {
                $this->stock->reverseDamage($loss, $user);
            }

            $loss->voided_at = now();
            $loss->voided_by = $user->id;
            $loss->void_reason = $reason;
            $loss->save();

            $this->logger->log('loss.voided', $loss, ['reason' => $reason], $loss->project_id);

            return $loss;
        });
    }
}
