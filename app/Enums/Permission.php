<?php

namespace App\Enums;

enum Permission: string
{
    case UsersManage = 'users.manage';
    case RolesManage = 'roles.manage';
    case SettingsManage = 'settings.manage';
    case ProjectsView = 'projects.view';
    case ProjectsManage = 'projects.manage';
    case ProjectsReopen = 'projects.reopen';
    case OrdersView = 'orders.view';
    case OrdersManage = 'orders.manage';
    case OrdersProgress = 'orders.progress';
    case OrdersComplete = 'orders.complete';
    case OrdersReopen = 'orders.reopen';
    case ComplaintsManage = 'complaints.manage';
    case AmountsView = 'amounts.view';
    case ExpensesManage = 'expenses.manage';
    case ReceiptsRecord = 'receipts.record';
    case ReturnsManage = 'returns.manage';
    case RefundsManage = 'refunds.manage';
    case StockView = 'stock.view';
    case StockManage = 'stock.manage';
    case StockAdjust = 'stock.adjust';
    case DamagesReport = 'damages.report';
    case LossesManage = 'losses.manage';
    case ReportsProfit = 'reports.profit';
    case FinanceView = 'finance.view';
    case FinanceManage = 'finance.manage';
    case TasksManage = 'tasks.manage';
    case TasksUpdateOwn = 'tasks.update_own';

    public function label(): string
    {
        return match ($this) {
            self::UsersManage => 'Kelola pengguna',
            self::RolesManage => 'Kelola hak akses',
            self::SettingsManage => 'Kelola pengaturan',
            self::ProjectsView => 'Lihat proyek',
            self::ProjectsManage => 'Kelola proyek',
            self::ProjectsReopen => 'Buka kembali proyek',
            self::OrdersView => 'Lihat pesanan',
            self::OrdersManage => 'Kelola pesanan',
            self::OrdersProgress => 'Progres pesanan',
            self::OrdersComplete => 'Selesaikan pesanan',
            self::OrdersReopen => 'Buka kembali pesanan',
            self::ComplaintsManage => 'Kelola komplain',
            self::AmountsView => 'Lihat nominal dan harga',
            self::ExpensesManage => 'Kelola pengeluaran',
            self::ReceiptsRecord => 'Catat penerimaan',
            self::ReturnsManage => 'Kelola retur',
            self::RefundsManage => 'Kelola refund',
            self::StockView => 'Lihat stok',
            self::StockManage => 'Kelola stok',
            self::StockAdjust => 'Penyesuaian stok',
            self::DamagesReport => 'Laporkan kerusakan',
            self::LossesManage => 'Kelola kerugian',
            self::ReportsProfit => 'Lihat profit proyek',
            self::FinanceView => 'Lihat laporan keuangan',
            self::FinanceManage => 'Catat transaksi keuangan',
            self::TasksManage => 'Kelola tugas',
            self::TasksUpdateOwn => 'Perbarui tugas sendiri',
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::UsersManage, self::RolesManage, self::SettingsManage => 'Sistem',
            self::ProjectsView, self::ProjectsManage, self::ProjectsReopen => 'Proyek',
            self::OrdersView, self::OrdersManage, self::OrdersProgress, self::OrdersComplete, self::OrdersReopen, self::ComplaintsManage => 'Pesanan',
            self::AmountsView, self::ExpensesManage, self::ReceiptsRecord, self::ReturnsManage, self::RefundsManage => 'Pengeluaran',
            self::StockView, self::StockManage, self::StockAdjust => 'Stok',
            self::DamagesReport, self::LossesManage => 'Kerugian',
            self::ReportsProfit, self::FinanceView, self::FinanceManage => 'Laporan',
            self::TasksManage, self::TasksUpdateOwn => 'Tugas',
        };
    }

    /**
     * Permission default per role. Permission bertanda ○ tidak aktif secara default.
     *
     * @return array<int, self>
     */
    public static function defaultsFor(RoleName $role): array
    {
        return match ($role) {
            RoleName::SuperAdmin, RoleName::Owner => self::cases(),
            RoleName::Finance => [
                self::ProjectsView,
                self::OrdersView,
                self::AmountsView, self::ExpensesManage, self::ReceiptsRecord,
                self::ReturnsManage, self::RefundsManage,
                self::StockView,
                self::LossesManage,
                self::ReportsProfit, self::FinanceView, self::FinanceManage,
                self::TasksUpdateOwn,
            ],
            RoleName::Purchase => [
                self::ProjectsView,
                self::OrdersView,
                self::AmountsView, self::ExpensesManage, self::ReceiptsRecord,
                self::ReturnsManage,
                self::StockView, self::StockManage,
                self::DamagesReport,
                self::TasksUpdateOwn,
            ],
            RoleName::Admin => [
                self::ProjectsView, self::ProjectsManage,
                self::OrdersView, self::OrdersManage, self::OrdersProgress, self::OrdersComplete, self::OrdersReopen,
                self::ComplaintsManage, self::ExpensesManage, self::ReceiptsRecord,
                self::ReturnsManage, self::RefundsManage, self::StockView, self::StockManage,
                self::DamagesReport, self::LossesManage, self::TasksManage, self::TasksUpdateOwn,
            ],
            RoleName::Staff => [
                self::ProjectsView, self::OrdersView, self::OrdersProgress, self::ReceiptsRecord,
                self::DamagesReport, self::TasksUpdateOwn,
            ],
        };
    }
}
