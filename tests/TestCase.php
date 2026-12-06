<?php

namespace Tests;

use App\Enums\Permission;
use App\Enums\RoleName;
use App\Http\Middleware\PreventDuplicateSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Menolak berjalan di luar database uji sebelum RefreshDatabase sempat mengosongkan tabel.
     *
     * @return array<class-string, class-string>
     */
    protected function setUpTraits()
    {
        $database = config('database.connections.'.config('database.default').'.database');

        if ($database !== 'pmsystem_test') {
            throw new RuntimeException("Tes hanya boleh memakai pmsystem_test, bukan {$database}.");
        }

        return parent::setUpTraits();
    }

    /**
     * Pengguna dengan permission default perannya, ditambah atau dikurangi sesuai kebutuhan tes.
     *
     * @param  array<int, Permission>  $grant
     * @param  array<int, Permission>  $revoke
     */
    protected function userWithRole(RoleName $role, array $grant = [], array $revoke = []): User
    {
        $user = User::factory()->role($role)->create();

        foreach ([...Permission::defaultsFor($role), ...$grant] as $permission) {
            if (! in_array($permission, $revoke, true)) {
                $user->role->permissions()->firstOrCreate(['permission' => $permission->value]);
            }
        }

        return $user;
    }

    protected function withSubmissionToken(?string $token = null): static
    {
        return $this->withHeader(PreventDuplicateSubmission::HEADER, $token ?? Str::uuid()->toString());
    }
}
