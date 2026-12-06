<?php

namespace Database\Seeders;

use App\Enums\FinancialType;
use App\Enums\Permission;
use App\Enums\RoleName;
use App\Models\FinancialCategory;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [];

        foreach (RoleName::cases() as $roleName) {
            $role = Role::query()->firstOrCreate(
                ['name' => $roleName->value],
                ['label' => $roleName->label()],
            );

            $roles[$roleName->value] = $role;

            foreach (Permission::defaultsFor($roleName) as $permission) {
                $role->permissions()->firstOrCreate(['permission' => $permission->value]);
            }
        }

        $password = $this->superAdminPassword();

        $superAdmin = User::query()->firstOrCreate(
            ['username' => 'superadmin'],
            [
                'name' => 'Super Admin',
                'email' => env('SUPER_ADMIN_EMAIL', 'superadmin@nouvity.local'),
                'password' => $password,
                'role_id' => $roles[RoleName::SuperAdmin->value]->id,
                'is_active' => true,
            ],
        );

        $superAdmin->forceFill([
            'role_id' => $roles[RoleName::SuperAdmin->value]->id,
            'is_active' => true,
        ])->save();

        $defaults = [
            'stock_reserve' => (string) Setting::DEFAULT_STOCK_RESERVE,
            'upload_limit_mb' => (string) Setting::DEFAULT_UPLOAD_LIMIT_MB,
            'app_name' => 'Nouvity PMSystem',
        ];

        foreach ($defaults as $key => $value) {
            Setting::query()->firstOrCreate(['key' => $key], ['value' => $value]);
        }

        $categories = [
            ['name' => 'Pembayaran Pelanggan', 'type' => FinancialType::Masuk],
            ['name' => 'Pemasukan Lain', 'type' => FinancialType::Masuk],
            ['name' => 'Operasional', 'type' => FinancialType::Keluar],
            ['name' => 'Gaji', 'type' => FinancialType::Keluar],
            ['name' => 'Sewa', 'type' => FinancialType::Keluar],
            ['name' => 'Lain-lain', 'type' => FinancialType::Keluar],
        ];

        foreach ($categories as $category) {
            FinancialCategory::query()->firstOrCreate(
                ['name' => $category['name'], 'type' => $category['type']],
                ['is_active' => true],
            );
        }
    }

    private function superAdminPassword(): string
    {
        $existing = env('SUPER_ADMIN_PASSWORD');

        if (is_string($existing) && $existing !== '') {
            return $existing;
        }

        $password = Str::password(16, symbols: false);
        $path = base_path('.env');
        $contents = file_exists($path) ? file_get_contents($path) : '';

        if (! str_contains($contents, 'SUPER_ADMIN_PASSWORD=')) {
            file_put_contents($path, rtrim($contents, "\n")."\nSUPER_ADMIN_PASSWORD={$password}\n");
        }

        return $password;
    }
}
