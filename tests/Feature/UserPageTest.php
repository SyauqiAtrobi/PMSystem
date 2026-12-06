<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\RoleName;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\ScenarioTestCase;

class UserPageTest extends ScenarioTestCase
{
    /**
     * @return array<string, mixed>
     */
    private function payload(int $roleId, string $username = 'nama.baru'): array
    {
        return ['name' => 'Nama Baru', 'username' => $username, 'email' => $username.'@example.test', 'role_id' => $roleId, 'password' => 'rahasia-123'];
    }

    public function test_tabs_follow_permission_and_super_admin_matrix_is_locked(): void
    {
        $staff = $this->userWithRole(RoleName::Staff, grant: [Permission::RolesManage]);
        $this->get(route('users.index'))->assertOk()
            ->assertSee('id="users-table"', false)->assertSee('data-role-permissions', false)->assertSee('Penuh dan terkunci')
            ->assertSee('id="user-username-help"', false)->assertDontSee('onclick=', false);

        $this->actingAs($staff);
        $this->get(route('users.index'))->assertOk()->assertDontSee('users-table')->assertDontSee('user-form')->assertSee('data-role-permissions', false);
        $this->getJson(route('users.data'))->assertForbidden();

        $this->actingAs($this->userWithRole(RoleName::Admin, grant: [Permission::UsersManage]));
        $this->get(route('users.index', ['tab' => 'roles']))->assertOk()->assertSee('users-table')->assertDontSee('data-role-permissions', false);
    }

    public function test_page_is_forbidden_without_either_permission(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Staff));
        $this->get(route('users.index'))->assertForbidden();
    }

    public function test_only_super_admin_can_create_or_change_super_admins(): void
    {
        $superRole = $this->owner->role_id;
        $manager = $this->userWithRole(RoleName::Admin, grant: [Permission::UsersManage]);
        $this->userWithRole(RoleName::SuperAdmin);
        $password = $this->owner->password;
        $this->actingAs($manager);

        $this->send('POST', route('users.store'), $this->payload($superRole))->assertStatus(422)->assertJsonValidationErrors('role_id');
        $this->send('PUT', route('users.update', $manager), $this->payload($superRole))->assertStatus(422)->assertJsonValidationErrors('role_id');
        $this->send('PUT', route('users.update', $this->owner), $this->payload($manager->role_id))->assertForbidden();
        $this->send('PATCH', route('users.status', $this->owner), ['is_active' => false])->assertForbidden();
        $this->send('PATCH', route('users.password', $this->owner), ['password' => 'diambil-alih'])->assertForbidden();
        $this->assertSame([$superRole, true, $password], [$this->owner->fresh()->role_id, $this->owner->fresh()->is_active, $this->owner->fresh()->password]);

        $rows = collect($this->getJson(route('users.data'))->assertOk()->json('data.items'))->keyBy('id');
        $this->assertFalse($rows[$this->owner->id]['can_update']);
        $this->assertTrue($rows[$manager->id]['can_update']);
        $this->send('POST', route('users.store'), $this->payload($manager->role_id))->assertCreated();
    }

    public function test_password_reset_ends_other_sessions_and_is_logged_without_password(): void
    {
        $staff = $this->userWithRole(RoleName::Staff);
        DB::table('sessions')->insert(['id' => 'sesi-lama', 'user_id' => $staff->id, 'payload' => '', 'last_activity' => time()]);

        $this->send('PATCH', route('users.password', $staff), ['password' => 'pendek'])->assertStatus(422)->assertJsonValidationErrors('password');
        $this->assertDatabaseHas('sessions', ['id' => 'sesi-lama']);
        $this->send('PATCH', route('users.password', $staff), ['password' => 'rahasia-baru'])->assertOk();

        $this->assertTrue(Hash::check('rahasia-baru', $staff->fresh()->password));
        $this->assertNotSame($staff->remember_token, $staff->fresh()->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'sesi-lama']);
        $this->send('POST', route('users.store'), $this->payload($staff->role_id))->assertCreated();
        $logs = ActivityLog::query()->where('event', 'like', 'user.%')->get();
        $this->assertCount(2, $logs);
        $this->assertDoesNotMatchRegularExpression('/rahasia|\$2y\$/', $logs->toJson());
    }

    public function test_saved_matrix_applies_to_the_role_immediately(): void
    {
        $staff = $this->userWithRole(RoleName::Staff);
        $url = route('roles.permissions', $staff->role);

        $this->actingAs($staff)->getJson(route('expenses.data'))->assertForbidden();
        $this->actingAs($this->owner)->send('PUT', $url, ['permissions' => ['expenses.manage', 'amounts.view', 'projects.view']])->assertOk();
        $this->actingAs($staff->fresh())->getJson(route('expenses.data'))->assertOk();
        $this->getJson(route('orders.data'))->assertForbidden();
        $this->send('PUT', $url, ['permissions' => ['users.manage']])->assertForbidden();

        $this->actingAs($this->owner);
        $this->send('PUT', $url, ['permissions' => ['tidak.ada']])->assertStatus(422);
        $this->send('PUT', route('roles.permissions', $this->owner->role), ['permissions' => []])->assertStatus(422);
        $this->assertDatabaseHas('activity_logs', ['event' => 'role.permissions', 'subject_id' => $staff->role_id]);
    }

    public function test_list_is_filtered_and_sorted(): void
    {
        $staff = $this->userWithRole(RoleName::Staff);
        $staff->update(['name' => 'AAA Staff', 'is_active' => false]);
        $ids = fn (array $query) => collect($this->getJson(route('users.data', $query))->assertOk()->json('data.items'))->pluck('id')->all();

        $this->assertSame([$staff->id], $ids(['status' => 'nonaktif']));
        $this->assertSame([$this->owner->id], $ids(['status' => 'aktif']));
        $this->assertSame([$staff->id], $ids(['role_id' => $staff->role_id]));
        $this->assertSame($staff->id, $ids(['sort' => 'name'])[0]);
        $this->assertSame(User::query()->count(), count($ids([])));
    }
}
