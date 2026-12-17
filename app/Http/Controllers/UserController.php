<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Enums\RoleName;
use App\Http\Controllers\Concerns\PaginatesLists;
use App\Http\Requests\RolePermissionsRequest;
use App\Http\Requests\UserPasswordRequest;
use App\Http\Requests\UserRequest;
use App\Http\Requests\UserStatusRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserController extends Controller
{
    use PaginatesLists;

    public function __construct(private ActivityLogger $logger) {}

    public function index(Request $request): View
    {
        Gate::any([Permission::UsersManage->value, Permission::RolesManage->value]) || abort(403);

        $roles = Role::query()->with('permissions')->orderBy('id')->get();

        return view('users.index', [
            'roles' => $roles,
            'assignableRoles' => $roles->reject(fn (Role $role): bool => $role->name === RoleName::SuperAdmin->value && ! $request->user()->isSuperAdmin()),
            'permissionGroups' => $this->permissionGroups(),
            'canManageUsers' => $request->user()->hasPermission(Permission::UsersManage),
            'canManageRoles' => $request->user()->hasPermission(Permission::RolesManage),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        Gate::authorize(Permission::UsersManage->value);

        $perPage = $this->perPage();

        $query = User::query()->with('role');

        if ($search = trim((string) $request->query('search'))) {
            $query->where(function ($builder) use ($search) {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('telegram_username', 'like', "%{$search}%");
            });
        }

        if ($roleId = $request->query('role_id')) {
            $query->where('role_id', $roleId);
        }

        if (in_array($request->query('status'), ['aktif', 'nonaktif'], true)) {
            $query->where('is_active', $request->query('status') === 'aktif');
        }

        if (! $request->filled('sort')) {
            $query->orderBy('name');
        }

        $totals = (clone $query)->reorder()->toBase()->selectRaw(
            'count(*) as total, coalesce(sum(case when is_active = 1 then 1 else 0 end), 0) as active',
        )->first();
        $summary = [
            'total' => (int) $totals->total,
            'active' => (int) $totals->active,
            'inactive' => (int) $totals->total - (int) $totals->active,
        ];

        $paginator = $this->sortList($query, ['name', 'username', 'email'])->paginate($perPage);

        return $this->listResponse($paginator, fn (User $user) => [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'phone' => $user->phone,
            'telegram_username' => $user->telegram_username,
            'role_id' => $user->role_id,
            'role_label' => $user->roleLabel(),
            'is_active' => $user->is_active,
            'can_update' => $request->user()->can('update', $user),
        ], ['summary' => $summary]);
    }

    public function store(UserRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = User::query()->create($data + ['is_active' => true]);
        $this->logger->log('user.created', $user, ['username' => $user->username, 'role_id' => $user->role_id]);

        return ApiResponse::success('Pengguna ditambahkan.', ['id' => $user->id], 201);
    }

    public function update(UserRequest $request, User $user): JsonResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($user, $data): void {
            $this->assertLastSuperAdmin($user, (int) $data['role_id'], $user->is_active);
            $before = $user->only(array_keys($data));
            $user->update($data);
            $this->logger->log('user.updated', $user, ['before' => $before, 'after' => $user->only(array_keys($data))]);
        });

        return ApiResponse::success('Pengguna diperbarui.');
    }

    public function status(UserStatusRequest $request, User $user): JsonResponse
    {
        $data = $request->validated();

        $active = (bool) $data['is_active'];

        DB::transaction(function () use ($user, $active): void {
            $this->assertLastSuperAdmin($user, (int) $user->role_id, $active);
            $user->update(['is_active' => $active]);
            $this->logger->log('user.status', $user, ['is_active' => $active]);
        });

        return ApiResponse::success($active ? 'Pengguna diaktifkan.' : 'Pengguna dinonaktifkan.');
    }

    public function resetPassword(UserPasswordRequest $request, User $user): JsonResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($request, $user, $data): void {
            $user->changePassword($data['password'], $request->session()->getId());
            $this->logger->log('user.password_reset', $user);
        });

        return ApiResponse::success('Password diatur ulang.');
    }

    public function updatePermissions(RolePermissionsRequest $request, Role $role): JsonResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($role, $data): void {
            $before = $role->permissionNames();
            $role->permissions()->delete();

            foreach (array_unique($data['permissions'] ?? []) as $permission) {
                $role->permissions()->create(['permission' => $permission]);
            }

            $this->logger->log('role.permissions', $role, ['before' => $before, 'after' => array_values(array_unique($data['permissions'] ?? []))]);
        });

        return ApiResponse::success('Hak akses disimpan.');
    }

    private function assertLastSuperAdmin(User $user, int $newRoleId, bool $active): void
    {
        $superRoleId = (int) Role::query()->where('name', RoleName::SuperAdmin->value)->value('id');
        $isSuperAdmin = (int) $user->role_id === $superRoleId;

        if (! $isSuperAdmin) {
            return;
        }

        $stillSuper = $newRoleId === $superRoleId && $active;

        if ($stillSuper) {
            return;
        }

        $othersActive = User::query()
            ->where('role_id', $superRoleId)
            ->where('is_active', true)
            ->lockForUpdate()
            ->pluck('id')
            ->contains(fn (int $id): bool => $id !== $user->id);

        if (! $othersActive) {
            throw ValidationException::withMessages([
                'role_id' => 'Super Admin aktif terakhir tidak dapat dinonaktifkan atau diturunkan.',
            ]);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function permissionGroups(): array
    {
        $groups = [];

        foreach (Permission::cases() as $permission) {
            $groups[$permission->group()][] = [
                'value' => $permission->value,
                'label' => $permission->label(),
            ];
        }

        return $groups;
    }
}
