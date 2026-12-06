<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'project_id', 'subject_type', 'subject_id', 'event', 'changes'])]
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Nama kejadian untuk ditampilkan. Kejadian tanpa terjemahan tampil apa adanya.
     */
    public function label(): string
    {
        // Bukan $this->changes: nama itu milik properti internal Eloquent.
        $changes = $this->getAttribute('changes') ?? [];

        return match ($this->event) {
            'order.created' => 'Pesanan dibuat',
            'order.updated' => 'Pesanan diubah',
            'order.status' => 'Status menjadi '.(OrderStatus::tryFrom($changes['status'] ?? '')?->label() ?? '-'),
            'order.completed' => 'Pesanan diselesaikan',
            'order.reopened' => 'Pesanan dibuka kembali',
            'order.cancelled' => 'Pesanan dibatalkan',
            'order.item_checked' => ($changes['checked'] ?? false) ? 'Item dicentang' : 'Centang item dilepas',
            'expense.created' => 'Pengeluaran dicatat',
            'expense.updated' => 'Pengeluaran diubah',
            'expense.voided' => 'Pengeluaran dibatalkan',
            'project.completed' => 'Proyek diselesaikan',
            'project.cancelled' => 'Proyek dibatalkan',
            'project.reopened' => 'Proyek dibuka kembali',
            'receipt.created' => 'Penerimaan barang dicatat',
            'allocation.created' => 'Stok dialokasikan',
            'allocation.released' => 'Alokasi stok dilepas',
            'stock.manual_in' => 'Stok manual dicatat',
            'stock.transferred' => 'Stok dipindahkan',
            'return.customer_created' => 'Retur pelanggan dicatat',
            'return.supplier_created' => 'Retur supplier dicatat',
            'return.cancelled' => 'Retur dibatalkan',
            'return.closed' => 'Retur ditutup',
            'return.replacement_issued' => 'Barang pengganti dikirim',
            'return.replacement_cancelled' => 'Barang pengganti dibatalkan',
            'refund.created' => 'Refund dicatat',
            'refund.realized' => 'Refund direalisasikan',
            'refund.cancelled' => 'Refund dibatalkan',
            'loss.created' => 'Kerugian dicatat',
            'loss.reported' => 'Kerusakan dilaporkan',
            'loss.verified' => 'Kerusakan diverifikasi',
            'loss.rejected' => 'Laporan kerusakan ditolak',
            'loss.voided' => 'Kerugian dibatalkan',
            'finance.created' => 'Transaksi kas dicatat',
            'finance.updated' => 'Transaksi kas diubah',
            'finance.voided' => 'Transaksi kas dibatalkan',
            'complaint.created' => 'Komplain dicatat',
            'complaint.updated' => 'Komplain diperbarui',
            'task.created' => 'Tugas dibuat',
            'task.updated' => 'Tugas diubah',
            'task.progress' => 'Progres tugas diperbarui',
            'task.deleted' => 'Tugas dihapus',
            'user.created' => 'Pengguna ditambahkan',
            'user.updated' => 'Pengguna diubah',
            'user.status' => ($changes['is_active'] ?? false) ? 'Pengguna diaktifkan' : 'Pengguna dinonaktifkan',
            'user.password_reset' => 'Password pengguna diatur ulang',
            'profile.updated' => 'Profil diubah',
            'profile.password' => 'Password sendiri diubah',
            'setting.updated' => 'Pengaturan diubah',
            'role.permissions' => 'Hak akses peran diubah',
            default => $this->event,
        };
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
