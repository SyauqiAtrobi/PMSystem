<?php

namespace Database\Seeders;

use App\Enums\FinancialType;
use App\Enums\OrderStatus;
use App\Enums\RoleName;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Complaint;
use App\Models\DailyTask;
use App\Models\Expense;
use App\Models\ExpenseItem;
use App\Models\FinancialCategory;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Project;
use App\Models\Role;
use App\Models\StockLot;
use App\Models\StockReturn;
use App\Models\User;
use App\Services\DocumentNumberService;
use App\Services\FinancialTransactionService;
use App\Services\LossService;
use App\Services\OrderService;
use App\Services\ProjectService;
use App\Services\PurchaseService;
use App\Services\ReturnService;
use App\Services\StockService;
use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Data contoh yang lengkap untuk keperluan demo dan pengembangan.
 *
 * Seluruh data dibuat lewat service aplikasi pada tanggal mundur (Carbon::setTestNow),
 * sehingga nomor dokumen, stok, refund, kerugian, dan log aktivitas konsisten dengan alur asli.
 *
 * Jalankan: php artisan db:seed --class=DemoDataSeeder
 */
class DemoDataSeeder extends Seeder
{
    /** Kata sandi akun contoh (Admin dan Staff). Super Admin tetap memakai SUPER_ADMIN_PASSWORD. */
    public const DEMO_PASSWORD = 'Demo#2026pm';

    private Carbon $base;

    private User $admin;

    /** @var array<string, User> */
    private array $staff = [];

    public function run(): void
    {
        if (! Role::query()->exists()) {
            $this->call(DatabaseSeeder::class);
        }

        if (Project::query()->exists()) {
            $this->command?->warn('Data proyek sudah ada. Jalankan "php artisan migrate:fresh --seed" lalu seeder ini untuk data bersih.');

            return;
        }

        $this->base = Carbon::now()->startOfDay();

        DB::transaction(function (): void {
            $this->seedUsers();
            Auth::setUser($this->admin);

            $this->seedGeneralStock();
            $this->seedSeragam();
            $this->seedMerchandise();
            $this->seedKaosLari();
            $this->seedHampers();
            $this->seedBannerBatal();
            $this->seedSeminarKit();
            $this->seedFinance();
            $this->seedTasks();
        });

        Carbon::setTestNow();
        $this->command?->info('Data contoh selesai dibuat. Akun contoh: admin.rina, budi, siti, dimas (kata sandi di DemoDataSeeder::DEMO_PASSWORD).');
    }

    private function seedUsers(): void
    {
        $roles = Role::query()->pluck('id', 'name');

        $accounts = [
            ['rina', 'Rina Wulandari', 'admin.rina', RoleName::Admin, '+6281211110001'],
            ['budi', 'Budi Santoso', 'budi', RoleName::Staff, '+6281211110002'],
            ['siti', 'Siti Aminah', 'siti', RoleName::Staff, '+6281211110003'],
            ['dimas', 'Dimas Prakoso', 'dimas', RoleName::Staff, '+6281211110004'],
        ];

        foreach ($accounts as [$key, $name, $username, $role, $phone]) {
            $user = User::query()->firstOrCreate(
                ['username' => $username],
                [
                    'name' => $name,
                    'email' => $username.'@nouvity.local',
                    'password' => self::DEMO_PASSWORD,
                    'role_id' => $roles[$role->value],
                    'phone' => $phone,
                    'is_active' => true,
                ],
            );

            if ($key === 'rina') {
                $this->admin = $user;
            } else {
                $this->staff[$key] = $user;
            }
        }
    }

    private function seedGeneralStock(): void
    {
        $stock = app(StockService::class);

        $this->at(60, function () use ($stock): void {
            $stock->manualIn(null, 'Kertas Art Paper A3', 'rim', 25, 85000, $this->admin, 'Stok awal gudang');
            $stock->manualIn(null, 'Plastik Packing 30x40', 'pak', 40, 18000, $this->admin, 'Stok awal gudang');
            $stock->manualIn(null, 'Pita Satin 2 cm', 'roll', 60, 7500, $this->admin, 'Stok awal gudang');
        });

        $this->at(12, function () use ($stock): void {
            $lot = StockLot::query()->where('name', 'Plastik Packing 30x40')->firstOrFail();
            $stock->adjust($lot, -3, 'Selisih stok opname bulanan', $this->admin);
        });
    }

    private function seedSeragam(): void
    {
        $project = $this->project('Seragam Kerja PT Maju Jaya', 'Pengadaan seragam, topi, dan perlengkapan kerja untuk seluruh divisi PT Maju Jaya.', 'budi', 78, 15, 'berjalan', ['siti']);

        $a1 = $this->order($project, 70, [
            'company_name' => 'PT Maju Jaya',
            'pic_name' => 'Hendra Wijaya',
            'phone' => '081377770001',
            'shipping_address' => 'Jl. Industri Raya No. 12, Cikarang, Bekasi',
            'notes' => 'Bordir logo di dada kiri, kemasan per departemen.',
            'invoice_sent' => true,
        ], [
            ['name' => 'Kemeja Polo Navy', 'unit' => 'pcs', 'qty' => 120, 'unit_price' => 98000],
            ['name' => 'Topi Bordir Logo', 'unit' => 'pcs', 'qty' => 120, 'unit_price' => 27500],
        ]);

        $expense = $this->buy($project, 68, 'Kain polo dan topi — Konveksi Sinar Garment', [
            ['Kemeja Polo Navy', 'pcs', 120, 62000, $this->item($a1, 'Kemeja Polo Navy')],
            ['Topi Bordir Logo', 'pcs', 120, 16000, $this->item($a1, 'Topi Bordir Logo')],
        ]);
        $this->receive($expense->items[0], 60, 120);
        $this->receive($expense->items[1], 58, 70, 'Tahap pertama');
        $this->receive($expense->items[1], 55, 50, 'Tahap kedua, lengkap');
        $this->progress($a1, [66 => OrderStatus::DesignApprove, 62 => OrderStatus::SiapProduksi, 54 => OrderStatus::SiapKirim]);
        $this->complete($a1, 53);

        $this->payment($project, $a1, 69, 5700000 + 6000000, 'DP 50% seragam PT Maju Jaya');
        $this->payment($project, $a1, 52, 5700000 + 6000000, 'Pelunasan seragam PT Maju Jaya');

        $this->complaint($project, $a1, 45, 'Ukuran topi sebagian terlalu kecil menurut pelanggan.', 'ditangani');
        $this->complaint($project, null, 8, 'Pelanggan menanyakan jadwal pengiriman gelombang berikutnya.', 'baru');

        $a2 = $this->order($project, 40, [
            'company_name' => 'PT Maju Jaya',
            'pic_name' => 'Dewi Lestari',
            'phone' => '081377770002',
            'shipping_address' => 'Gudang 3, Jl. Industri Raya No. 12, Cikarang, Bekasi',
            'invoice_sent' => true,
        ], [
            ['name' => 'Rompi Safety Reflektif', 'unit' => 'pcs', 'qty' => 40, 'unit_price' => 135000],
        ]);

        $expense = $this->buy($project, 38, 'Rompi safety — CV Mitra Safety', [
            ['Rompi Safety Reflektif', 'pcs', 40, 92000, $this->item($a2, 'Rompi Safety Reflektif')],
        ]);
        $this->receive($expense->items[0], 30, 25, 'Sisa 15 menyusul');
        $this->progress($a2, [36 => OrderStatus::DesignApprove, 29 => OrderStatus::SiapProduksi]);
        $this->payment($project, $a2, 39, 2700000, 'DP rompi safety divisi gudang');

        $this->order($project, 5, [
            'company_name' => 'PT Maju Jaya',
            'pic_name' => 'Hendra Wijaya',
            'phone' => '081377770001',
            'shipping_address' => 'Jl. Industri Raya No. 12, Cikarang, Bekasi',
            'notes' => 'Menunggu persetujuan desain hoodie.',
        ], [
            ['name' => 'Jaket Hoodie Fleece', 'unit' => 'pcs', 'qty' => 60, 'unit_price' => 210000],
            ['name' => 'Name Tag Akrilik', 'unit' => 'pcs', 'qty' => 60, 'unit_price' => 12000, 'tracks_stock' => false],
        ]);
    }

    private function seedMerchandise(): void
    {
        $project = $this->project('Merchandise Peluncuran Produk', 'Merchandise acara peluncuran produk baru CV Kreasi Digital.', 'siti', 55, 25, 'berjalan', ['dimas']);

        $b1 = $this->order($project, 50, [
            'company_name' => 'CV Kreasi Digital',
            'pic_name' => 'Anindya Putri',
            'phone' => '081355550101',
            'shipping_address' => 'Jl. Braga No. 45, Bandung',
            'notes' => 'Sablon satu warna, kemas individual.',
            'invoice_sent' => true,
        ], [
            ['name' => 'Tumbler Stainless 500 ml', 'unit' => 'pcs', 'qty' => 200, 'unit_price' => 68000],
            ['name' => 'Tote Bag Kanvas', 'unit' => 'pcs', 'qty' => 200, 'unit_price' => 32000],
        ]);

        $expense = $this->buy($project, 48, 'Tumbler dan tote bag — Supplier Prima Goods', [
            ['Tumbler Stainless 500 ml', 'pcs', 210, 41000, $this->item($b1, 'Tumbler Stainless 500 ml')],
            ['Tote Bag Kanvas', 'pcs', 200, 17500, $this->item($b1, 'Tote Bag Kanvas')],
        ]);
        $this->receive($expense->items[0], 40, 210);
        $this->receive($expense->items[1], 40, 200);
        $this->payment($project, $b1, 49, 10000000, 'DP merchandise peluncuran produk');

        $this->progress($b1, [46 => OrderStatus::DesignApprove, 42 => OrderStatus::SiapProduksi, 36 => OrderStatus::SiapKirim]);

        $supplierReturn = $this->at(38, fn () => app(ReturnService::class)->createSupplierReturn([
            'expense_item_id' => $expense->items[0]->id,
            'qty' => 6,
            'resolution' => 'refund',
            'reason' => 'Enam tumbler penyok saat diterima.',
            'return_date' => $this->day(38),
        ], $this->admin));
        $this->settleReturn($supplierReturn, 36);

        $this->complete($b1, 33);

        $customerReturn = $this->at(25, fn () => app(ReturnService::class)->createCustomerReturn([
            'order_item_id' => $this->item($b1, 'Tote Bag Kanvas')->id,
            'qty' => 8,
            'condition' => 'rusak',
            'resolution' => 'refund',
            'reason' => 'Jahitan tote bag lepas, dikembalikan pelanggan.',
            'return_date' => $this->day(25),
        ], $this->admin));
        $this->settleReturn($customerReturn, 23);

        $this->complaint($project, $b1, 28, 'Posisi logo pada tote bag sedikit miring.', 'selesai', 'Pelanggan menerima kompensasi sebagian dan permintaan maaf.');
        $this->at(21, function () use ($project, $b1): void {
            $refund = app(ReturnService::class)->createRefund([
                'project_id' => $project->id,
                'order_id' => $b1->id,
                'kind' => 'kompensasi',
                'amount' => 300000,
                'notes' => 'Kompensasi logo miring pada tote bag.',
            ], $this->admin);
            app(ReturnService::class)->realizeRefund($refund, $this->day(20), $this->admin);
        });

        $tumblers = StockLot::query()->where('name', 'Tumbler Stainless 500 ml')->where('project_id', $project->id)->firstOrFail();
        $this->at(20, function () use ($tumblers): void {
            $loss = app(LossService::class)->report([
                'stock_lot_id' => $tumblers->id,
                'qty' => 2,
                'cause' => 'Terjatuh saat bongkar muat',
                'description' => 'Dua tumbler penyok saat dipindahkan di gudang.',
                'incident_date' => $this->day(20),
            ], $this->admin, true);
            $this->at(19, fn () => app(LossService::class)->verify($loss, $this->admin));
        });

        $this->at(10, function () use ($project): void {
            $loss = app(LossService::class)->report([
                'project_id' => $project->id,
                'item_name' => 'Kemasan sampel box',
                'qty' => 5,
                'amount' => 150000,
                'cause' => 'Basah kena rembesan atap',
                'description' => 'Sampel kemasan rusak karena kebocoran.',
                'incident_date' => $this->day(10),
            ], $this->admin, true);
            $this->at(9, fn () => app(LossService::class)->reject($loss, 'Sampel sudah tidak dipakai, bukan kerugian proyek.', $this->admin));
        });

        $this->at(3, function () use ($tumblers): void {
            $lot = StockLot::query()->find($tumblers->id);

            if ($lot !== null && $lot->qty_on_hand > 0) {
                app(LossService::class)->report([
                    'stock_lot_id' => $lot->id,
                    'qty' => 1,
                    'cause' => 'Goresan pada badan',
                    'description' => 'Satu tumbler tergores, menunggu verifikasi.',
                    'incident_date' => $this->day(3),
                ], $this->staff['dimas'], false);
            }
        });

        $b2 = $this->order($project, 14, [
            'company_name' => 'CV Kreasi Digital',
            'pic_name' => 'Anindya Putri',
            'phone' => '081355550101',
            'shipping_address' => 'Jl. Braga No. 45, Bandung',
            'invoice_sent' => true,
        ], [
            ['name' => 'Notebook Hardcover A5', 'unit' => 'pcs', 'qty' => 150, 'unit_price' => 45000],
        ]);
        $expense = $this->buy($project, 12, 'Notebook hardcover — Percetakan Mandala', [
            ['Notebook Hardcover A5', 'pcs', 150, 27000, $this->item($b2, 'Notebook Hardcover A5')],
        ]);
        $this->receive($expense->items[0], 6, 150);
        $this->progress($b2, [11 => OrderStatus::DesignApprove, 8 => OrderStatus::SiapProduksi, 3 => OrderStatus::SiapKirim]);
        $this->payment($project, $b2, 13, 3375000, 'DP notebook batch 2');
    }

    private function seedKaosLari(): void
    {
        $project = $this->project('Kaos Komunitas Lari Jakarta', 'Kaos dan medali finisher untuk acara lari komunitas.', 'dimas', 130, -60, 'berjalan', ['budi']);

        $c1 = $this->order($project, 125, [
            'company_name' => 'Jakarta Runners Club',
            'pic_name' => 'Bagas Pramudya',
            'phone' => '081399990201',
            'shipping_address' => 'Jl. Senayan No. 8, Jakarta Pusat',
            'invoice_sent' => true,
        ], [
            ['name' => 'Kaos Dri-Fit Finisher', 'unit' => 'pcs', 'qty' => 150, 'unit_price' => 89000],
        ]);
        $expense = $this->buy($project, 123, 'Kaos dri-fit — Konveksi Garuda', [
            ['Kaos Dri-Fit Finisher', 'pcs', 150, 52000, $this->item($c1, 'Kaos Dri-Fit Finisher')],
        ]);
        $this->receive($expense->items[0], 115, 150);
        $this->progress($c1, [120 => OrderStatus::DesignApprove, 117 => OrderStatus::SiapProduksi, 110 => OrderStatus::SiapKirim]);
        $this->complete($c1, 108);
        $this->payment($project, $c1, 124, 6675000, 'DP kaos komunitas lari');
        $this->payment($project, $c1, 107, 6675000, 'Pelunasan kaos komunitas lari');

        $c2 = $this->order($project, 110, [
            'company_name' => 'Jakarta Runners Club',
            'pic_name' => 'Bagas Pramudya',
            'phone' => '081399990201',
            'shipping_address' => 'Jl. Senayan No. 8, Jakarta Pusat',
            'invoice_sent' => true,
        ], [
            ['name' => 'Medali Finisher Logam', 'unit' => 'pcs', 'qty' => 300, 'unit_price' => 25000],
        ]);
        $expense = $this->buy($project, 108, 'Medali finisher — Kriya Logam', [
            ['Medali Finisher Logam', 'pcs', 320, 14000, $this->item($c2, 'Medali Finisher Logam')],
        ]);
        $this->receive($expense->items[0], 100, 320);
        $this->progress($c2, [106 => OrderStatus::DesignApprove, 103 => OrderStatus::SiapProduksi, 97 => OrderStatus::SiapKirim]);
        $this->complete($c2, 95);
        $this->payment($project, $c2, 109, 7500000, 'Pembayaran penuh medali finisher');

        $this->at(92, fn () => app(StockService::class)->transferAllToGeneral($project->fresh(), $this->admin));
        $this->complaint($project, $c1, 100, 'Warna kaos sedikit berbeda dari contoh.', 'selesai', 'Dijelaskan perbedaan layar dan cetak, pelanggan menerima.');
        $this->at(90, fn () => app(ProjectService::class)->complete($project->fresh(), $this->admin));
    }

    private function seedHampers(): void
    {
        $project = $this->project('Hampers Lebaran Karyawan', 'Paket hampers untuk karyawan menjelang Lebaran.', 'budi', -25, -60, 'belum_dimulai', ['siti']);

        $this->order($project, 1, [
            'company_name' => 'PT Cahaya Sentosa',
            'pic_name' => 'Maya Anggraini',
            'phone' => '081366660301',
            'shipping_address' => 'Jl. Gatot Subroto Kav. 21, Jakarta Selatan',
            'invoice_sent' => true,
        ], [
            ['name' => 'Kotak Hampers Premium', 'unit' => 'pcs', 'qty' => 250, 'unit_price' => 95000],
            ['name' => 'Kartu Ucapan Custom', 'unit' => 'pcs', 'qty' => 250, 'unit_price' => 4500, 'tracks_stock' => false],
        ]);
    }

    private function seedBannerBatal(): void
    {
        $project = $this->project('Banner Kampanye Walikota', 'Spanduk dan banner kampanye. Dibatalkan oleh klien.', 'siti', 95, 20, 'berjalan', []);

        $order = $this->order($project, 90, [
            'company_name' => 'Tim Relawan Pelita',
            'pic_name' => 'Rudi Hartono',
            'phone' => '081344440401',
            'shipping_address' => 'Jl. Merdeka No. 3, Surabaya',
        ], [
            ['name' => 'Spanduk Vinyl 3x1 m', 'unit' => 'lembar', 'qty' => 40, 'unit_price' => 120000],
        ]);

        $this->at(85, fn () => app(OrderService::class)->cancel($order, 'Klien membatalkan kontrak karena perubahan anggaran.', $this->admin));
        $this->at(84, fn () => app(ProjectService::class)->cancel($project->fresh(), 'Klien membatalkan seluruh pesanan.', $this->admin));
    }

    private function seedSeminarKit(): void
    {
        $project = $this->project('Seminar Kit Universitas Nusantara', 'Perlengkapan peserta seminar nasional.', 'siti', 22, 14, 'berjalan', ['dimas', 'budi']);

        $f1 = $this->order($project, 20, [
            'company_name' => 'Universitas Nusantara',
            'pic_name' => 'Dr. Lukman Hakim',
            'phone' => '081322220501',
            'shipping_address' => 'Kampus Utama, Jl. Pendidikan No. 1, Yogyakarta',
            'is_self_pickup' => true,
            'invoice_sent' => true,
        ], [
            ['name' => 'Tas Seminar Kanvas', 'unit' => 'pcs', 'qty' => 300, 'unit_price' => 48000],
            ['name' => 'Block Note Sampul Kustom', 'unit' => 'pcs', 'qty' => 300, 'unit_price' => 15000],
            ['name' => 'Pulpen Promosi', 'unit' => 'pcs', 'qty' => 300, 'unit_price' => 6500],
        ]);

        $expense = $this->buy($project, 18, 'Tas dan block note — Supplier Prima Goods', [
            ['Tas Seminar Kanvas', 'pcs', 300, 28000, $this->item($f1, 'Tas Seminar Kanvas')],
            ['Block Note Sampul Kustom', 'pcs', 300, 8500, $this->item($f1, 'Block Note Sampul Kustom')],
        ]);
        $this->receive($expense->items[1], 8, 150, 'Gelombang pertama');

        $wrong = $this->buy($project, 17, 'Pulpen promosi — Toko ATK Sejahtera', [
            ['Pulpen Promosi', 'pcs', 300, 4000, $this->item($f1, 'Pulpen Promosi')],
        ]);
        $this->at(16, fn () => app(PurchaseService::class)->void($wrong, 'Spesifikasi tinta tidak sesuai permintaan.', $this->admin));
        $this->buy($project, 16, 'Pulpen promosi (pesan ulang) — Toko ATK Sejahtera', [
            ['Pulpen Promosi', 'pcs', 300, 4200, $this->item($f1, 'Pulpen Promosi')],
        ]);

        $this->at(7, function () use ($project, $expense): void {
            $return = app(ReturnService::class)->createSupplierReturn([
                'expense_item_id' => $expense->items[0]->id,
                'qty' => 20,
                'is_undelivered' => true,
                'resolution' => 'refund',
                'reason' => 'Supplier kehabisan bahan, 20 tas tidak jadi dikirim.',
                'return_date' => $this->day(7),
            ], $this->admin);
            unset($return, $project);
        });

        $this->progress($f1, [18 => OrderStatus::DesignApprove]);
        $this->payment($project, $f1, 19, 7200000, 'DP seminar kit 50%');
    }

    private function seedFinance(): void
    {
        $categories = FinancialCategory::query()->pluck('id', 'name');
        $service = app(FinancialTransactionService::class);

        $rows = [];

        foreach ([105, 75, 45, 15] as $daysAgo) {
            $rows[] = [FinancialType::Keluar, 'Sewa', $daysAgo, 8500000, 'Sewa kantor dan gudang bulanan'];
            $rows[] = [FinancialType::Keluar, 'Gaji', $daysAgo - 2, 24000000, 'Gaji karyawan bulanan'];
            $rows[] = [FinancialType::Keluar, 'Operasional', $daysAgo - 4, 1350000 + ($daysAgo * 1000), 'Listrik, internet, dan air'];
        }

        $rows[] = [FinancialType::Masuk, 'Pemasukan Lain', 60, 3500000, 'Jasa desain logo untuk klien luar proyek'];
        $rows[] = [FinancialType::Masuk, 'Pemasukan Lain', 22, 1800000, 'Penjualan sisa bahan kain'];
        $rows[] = [FinancialType::Keluar, 'Lain-lain', 33, 650000, 'Perbaikan mesin jahit'];
        $rows[] = [FinancialType::Keluar, 'Operasional', 9, 920000, 'Bensin dan ongkos kurir'];

        foreach ($rows as [$type, $category, $daysAgo, $amount, $description]) {
            $categoryId = $categories[$category] ?? null;

            if ($categoryId === null) {
                continue;
            }

            $this->at($daysAgo, fn () => $service->record([
                'type' => $type->value,
                'category_id' => $categoryId,
                'transaction_date' => $this->day($daysAgo),
                'amount' => $amount,
                'description' => $description,
            ], $this->admin));
        }

        $wrong = $this->at(30, fn () => $service->record([
            'type' => FinancialType::Keluar->value,
            'category_id' => $categories['Operasional'],
            'transaction_date' => $this->day(30),
            'amount' => 2750000,
            'description' => 'Input ganda biaya cetak (dibatalkan)',
        ], $this->admin));
        $this->at(29, fn () => $service->void($wrong, 'Terinput dua kali.', $this->admin));
    }

    private function seedTasks(): void
    {
        $projects = Project::query()->pluck('id', 'name');
        $seragam = $projects['Seragam Kerja PT Maju Jaya'] ?? null;
        $merch = $projects['Merchandise Peluncuran Produk'] ?? null;
        $seminar = $projects['Seminar Kit Universitas Nusantara'] ?? null;

        $tasks = [
            ['budi', 'Cek kualitas jahitan rompi safety', $seragam, -4, TaskPriority::Tinggi, TaskStatus::Selesai, 100, 'Rompi gelombang pertama sudah dicek, semua lolos.'],
            ['budi', 'Koordinasi pengiriman rompi sisa 15 pcs', $seragam, -1, TaskPriority::Tinggi, TaskStatus::Dikerjakan, 60, 'Supplier menjanjikan kirim lusa.'],
            ['budi', 'Siapkan invoice hoodie fleece', $seragam, 0, TaskPriority::Normal, TaskStatus::BelumDikerjakan, 0, null],
            ['budi', 'Follow up persetujuan desain hoodie', $seragam, 1, TaskPriority::Normal, TaskStatus::BelumDikerjakan, 0, null],
            ['siti', 'Verifikasi nota pembelian notebook', $merch, -3, TaskPriority::Normal, TaskStatus::Selesai, 100, 'Nota cocok dengan penerimaan barang.'],
            ['siti', 'Packing notebook batch 2', $merch, 0, TaskPriority::Tinggi, TaskStatus::Dikerjakan, 70, 'Sisa 45 box.'],
            ['siti', 'Kirim laporan progres ke CV Kreasi Digital', $merch, 0, TaskPriority::Normal, TaskStatus::BelumDikerjakan, 0, null],
            ['siti', 'Tagih pelunasan notebook batch 2', $merch, 2, TaskPriority::Tinggi, TaskStatus::BelumDikerjakan, 0, null],
            ['siti', 'Konfirmasi tas seminar pengganti', $seminar, -2, TaskPriority::Tinggi, TaskStatus::Dikerjakan, 40, 'Mencari supplier alternatif untuk 20 tas.'],
            ['dimas', 'Terima block note gelombang kedua', $seminar, 1, TaskPriority::Normal, TaskStatus::BelumDikerjakan, 0, null],
            ['dimas', 'Hitung ulang stok gudang umum', null, -5, TaskPriority::Rendah, TaskStatus::Selesai, 100, 'Selisih plastik packing sudah dicatat.'],
            ['dimas', 'Rapikan rak tumbler dan cek kerusakan', $merch, 0, TaskPriority::Normal, TaskStatus::Dikerjakan, 50, null],
            ['dimas', 'Foto dokumentasi barang masuk', $seminar, -1, TaskPriority::Rendah, TaskStatus::Selesai, 100, 'Foto sudah diunggah ke folder bersama.'],
            ['budi', 'Rekap pengeluaran mingguan', null, 0, TaskPriority::Normal, TaskStatus::BelumDikerjakan, 0, null],
            ['siti', 'Update status pesanan siap kirim', $merch, -6, TaskPriority::Rendah, TaskStatus::Selesai, 100, null],
            ['dimas', 'Cek stok pita satin untuk hampers', null, 2, TaskPriority::Rendah, TaskStatus::BelumDikerjakan, 0, null],
        ];

        foreach ($tasks as [$assignee, $title, $projectId, $offset, $priority, $status, $progress, $note]) {
            $date = $this->base->copy()->addDays($offset);

            $task = DailyTask::query()->create([
                'title' => $title,
                'description' => 'Tugas harian operasional proyek.',
                'assignee_id' => $this->staff[$assignee]->id,
                'project_id' => $projectId,
                'task_date' => $date->toDateString(),
                'deadline' => $date->copy()->setTime(17, 0),
                'priority' => $priority,
                'status' => $status,
                'progress' => $progress,
                'completed_at' => $status === TaskStatus::Selesai ? $date->copy()->setTime(15, 30) : null,
                'created_by' => $this->admin->id,
            ]);

            if ($note !== null) {
                $task->notes()->create(['user_id' => $this->staff[$assignee]->id, 'note' => $note]);
            }
        }
    }

    /**
     * @param  array<int, string>  $members
     */
    private function project(string $name, string $description, string $pic, int $startedDaysAgo, int $targetInDays, string $status, array $members): Project
    {
        return $this->at(max($startedDaysAgo, 0), function () use ($name, $description, $pic, $startedDaysAgo, $targetInDays, $status, $members): Project {
            $project = Project::query()->create([
                'code' => app(DocumentNumberService::class)->next('PRJ'),
                'name' => $name,
                'description' => $description,
                'pic_id' => $this->staff[$pic]->id,
                'start_date' => $this->base->copy()->subDays($startedDaysAgo)->toDateString(),
                'target_date' => $this->base->copy()->addDays($targetInDays)->toDateString(),
                'status' => $status,
                'created_by' => $this->admin->id,
            ]);

            $ids = array_map(fn (string $key): int => $this->staff[$key]->id, [$pic, ...$members]);
            $project->members()->sync(array_values(array_unique($ids)));

            return $project;
        });
    }

    /**
     * @param  array<string, mixed>  $header
     * @param  array<int, array<string, mixed>>  $items
     */
    private function order(Project $project, int $daysAgo, array $header, array $items): Order
    {
        return $this->at($daysAgo, fn () => app(OrderService::class)->create($project, $header + ['items' => $items], $this->admin));
    }

    private function item(Order $order, string $name): OrderItem
    {
        return $order->items->firstWhere('name', $name) ?? throw new \RuntimeException("Item {$name} tidak ditemukan.");
    }

    /**
     * @param  array<int, array{0: string, 1: string, 2: int, 3: float|int, 4: ?OrderItem}>  $lines
     */
    private function buy(Project $project, int $daysAgo, string $description, array $lines): Expense
    {
        $items = array_map(fn (array $line): array => [
            'name' => $line[0],
            'unit' => $line[1],
            'qty' => $line[2],
            'unit_price' => $line[3],
            'order_item_id' => $line[4]?->id,
        ], $lines);

        $amount = array_sum(array_map(fn (array $item): float => $item['qty'] * $item['unit_price'], $items));

        return $this->at($daysAgo, fn () => app(PurchaseService::class)->create($project, [
            'expense_date' => $this->day($daysAgo),
            'amount' => $amount,
            'description' => $description,
            'items' => $items,
        ], $this->admin));
    }

    private function receive(ExpenseItem $item, int $daysAgo, int $qty, ?string $notes = null): void
    {
        $this->at($daysAgo, fn () => app(StockService::class)->receive($item, $qty, $this->day($daysAgo), $this->staff['dimas'], null, $notes));
    }

    /**
     * Memajukan status pesanan; kunci adalah "berapa hari lalu".
     *
     * @param  array<int, OrderStatus>  $steps
     */
    private function progress(Order $order, array $steps): void
    {
        krsort($steps);

        foreach ($steps as $daysAgo => $status) {
            $this->at($daysAgo, fn () => app(OrderService::class)->advance($order->fresh(), $status, null, $this->admin));
        }
    }

    private function complete(Order $order, int $daysAgo): void
    {
        $this->at($daysAgo, function () use ($order): void {
            $orders = app(OrderService::class);
            $order = $order->fresh(['items']);

            foreach ($order->items as $item) {
                $orders->check($item, true, $this->admin);
            }

            $orders->complete($order->fresh(['items']), $this->admin);
        });
    }

    private function settleReturn(StockReturn $return, int $daysAgo): void
    {
        $this->at($daysAgo, function () use ($return, $daysAgo): void {
            $service = app(ReturnService::class);

            foreach ($return->refunds as $refund) {
                $service->realizeRefund($refund, $this->day($daysAgo), $this->admin);
            }

            $service->close($return->fresh(), $this->admin);
        });
    }

    private function payment(Project $project, Order $order, int $daysAgo, float|int $amount, string $description): void
    {
        $categoryId = FinancialCategory::query()->where('name', 'Pembayaran Pelanggan')->value('id');

        $this->at($daysAgo, fn () => app(FinancialTransactionService::class)->record([
            'type' => FinancialType::Masuk->value,
            'category_id' => $categoryId,
            'project_id' => $project->id,
            'order_id' => $order->id,
            'transaction_date' => $this->day($daysAgo),
            'amount' => $amount,
            'description' => $description,
        ], $this->admin));
    }

    private function complaint(Project $project, ?Order $order, int $daysAgo, string $description, string $status, ?string $resolution = null): void
    {
        $this->at($daysAgo, fn () => Complaint::query()->create([
            'project_id' => $project->id,
            'order_id' => $order?->id,
            'complaint_date' => $this->day($daysAgo),
            'description' => $description,
            'status' => $status,
            'resolution' => $resolution,
            'created_by' => $this->admin->id,
        ]));
    }

    private function at(int $daysAgo, Closure $callback): mixed
    {
        Carbon::setTestNow($this->base->copy()->subDays($daysAgo)->setTime(9 + ($daysAgo % 7), 15));

        try {
            return $callback();
        } finally {
            Carbon::setTestNow();
        }
    }

    private function day(int $daysAgo): string
    {
        return $this->base->copy()->subDays($daysAgo)->toDateString();
    }
}
