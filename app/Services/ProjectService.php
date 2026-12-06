<?php

namespace App\Services;

use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProjectService
{
    public function __construct(private ActivityLogger $logger) {}

    /**
     * @return array<int, string>
     */
    public function completionBarriers(Project $project): array
    {
        return array_column($this->barriers($project), 'message');
    }

    /**
     * Penghalang penutupan proyek (BR-01) beserta bagian tempat menyelesaikannya.
     *
     * @return array<int, array{section: string, message: string}>
     */
    public function barriers(Project $project): array
    {
        $barriers = [];

        $openOrders = $project->orders()
            ->whereNull('cancelled_at')
            ->whereNull('completed_at')
            ->count();

        if ($openOrders > 0) {
            $barriers[] = ['section' => 'orders', 'message' => "{$openOrders} pesanan belum selesai atau dibatalkan."];
        }

        $undelivered = DB::table('expense_items')
            ->join('expenses', 'expenses.id', '=', 'expense_items.expense_id')
            ->where('expenses.project_id', $project->id)
            ->whereNull('expenses.voided_at')
            ->selectRaw('expense_items.qty - COALESCE((SELECT SUM(qty) FROM goods_receipts WHERE goods_receipts.expense_item_id = expense_items.id AND goods_receipts.voided_at IS NULL AND goods_receipts.return_id IS NULL), 0) - COALESCE((SELECT SUM(qty) FROM returns WHERE returns.expense_item_id = expense_items.id AND returns.is_undelivered = 1 AND returns.status != \'dibatalkan\'), 0) as remaining')
            ->get()
            ->filter(fn ($row) => (int) $row->remaining > 0)
            ->count();

        if ($undelivered > 0) {
            $barriers[] = ['section' => 'shipments', 'message' => "{$undelivered} baris pembelian belum diterima lengkap."];
        }

        $openReturns = $project->returns()->where('status', 'diproses')->count();

        if ($openReturns > 0) {
            $barriers[] = ['section' => 'returns', 'message' => "{$openReturns} retur masih diproses."];
        }

        $openRefunds = DB::table('refunds')
            ->where('project_id', $project->id)
            ->where('status', 'diproses')
            ->count();

        if ($openRefunds > 0) {
            $barriers[] = ['section' => 'refunds', 'message' => "{$openRefunds} refund masih diproses."];
        }

        $openComplaints = $project->complaints()->where('status', '!=', 'selesai')->count();

        if ($openComplaints > 0) {
            $barriers[] = ['section' => 'complaints', 'message' => "{$openComplaints} komplain belum selesai."];
        }

        $stockOnHand = (int) DB::table('stock_lots')
            ->where('project_id', $project->id)
            ->sum('qty_on_hand');

        if ($stockOnHand > 0) {
            $barriers[] = ['section' => 'stock', 'message' => "{$stockOnHand} unit stok proyek belum dipindah ke stok umum."];
        }

        return $barriers;
    }

    public function complete(Project $project, User $user): Project
    {
        return DB::transaction(function () use ($project) {
            $project = Project::query()->lockForUpdate()->findOrFail($project->id);

            if ($project->status === ProjectStatus::Selesai) {
                throw ValidationException::withMessages(['project' => 'Proyek sudah selesai.']);
            }

            if ($project->status === ProjectStatus::Dibatalkan) {
                throw ValidationException::withMessages(['project' => 'Proyek sudah dibatalkan.']);
            }

            $barriers = $this->completionBarriers($project);

            if ($barriers !== []) {
                throw ValidationException::withMessages(['project' => $barriers]);
            }

            $project->status = ProjectStatus::Selesai;
            $project->completed_at = now();
            $project->save();

            $this->logger->log('project.completed', $project, [], $project->id);

            return $project;
        });
    }

    public function cancel(Project $project, string $reason, User $user): Project
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Alasan pembatalan wajib diisi.']);
        }

        return DB::transaction(function () use ($project, $reason) {
            $project = Project::query()->lockForUpdate()->findOrFail($project->id);

            if ($project->status === ProjectStatus::Dibatalkan) {
                throw ValidationException::withMessages(['project' => 'Proyek sudah dibatalkan.']);
            }

            $activeOrders = $project->orders()->whereNull('cancelled_at')->count();

            if ($activeOrders > 0) {
                throw ValidationException::withMessages([
                    'project' => "Masih ada {$activeOrders} pesanan aktif. Batalkan semua pesanan terlebih dahulu.",
                ]);
            }

            $barriers = $this->completionBarriers($project);

            if ($barriers !== []) {
                throw ValidationException::withMessages(['project' => $barriers]);
            }

            $project->status = ProjectStatus::Dibatalkan;
            $project->save();

            $this->logger->log('project.cancelled', $project, ['reason' => $reason], $project->id);

            return $project;
        });
    }

    public function reopen(Project $project, string $reason, User $user): Project
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Alasan wajib diisi.']);
        }

        return DB::transaction(function () use ($project, $reason) {
            $project = Project::query()->lockForUpdate()->findOrFail($project->id);

            if (! $project->isLocked()) {
                throw ValidationException::withMessages(['project' => 'Proyek belum selesai atau dibatalkan.']);
            }

            $project->status = ProjectStatus::Berjalan;
            $project->completed_at = null;
            $project->save();

            $this->logger->log('project.reopened', $project, ['reason' => $reason], $project->id);

            return $project;
        });
    }
}
