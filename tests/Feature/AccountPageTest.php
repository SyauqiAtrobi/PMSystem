<?php

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Models\ActivityLog;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\ScenarioTestCase;

class AccountPageTest extends ScenarioTestCase
{
    public function test_profile_page_has_three_separate_password_toggles(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Staff));
        $response = $this->get(route('profile.index'))->assertOk()->assertDontSee('onclick=', false);

        foreach (['current_password', 'password', 'password_confirmation'] as $name) {
            $response->assertSee('aria-controls="password-'.$name.'"', false);
        }

        $this->assertSame(3, substr_count((string) $response->getContent(), 'data-password-toggle'));
    }

    public function test_profile_update_only_changes_name_and_phone(): void
    {
        $staff = $this->userWithRole(RoleName::Staff);
        $this->actingAs($staff);

        $this->send('PUT', route('profile.update'), ['name' => ''])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->send('PUT', route('profile.update'), [
            'name' => 'Nama Saya', 'phone' => '0812', 'username' => 'lain', 'role_id' => $this->owner->role_id, 'is_active' => false,
        ])->assertOk()->assertJsonPath('data.name', 'Nama Saya');

        $fresh = $staff->fresh();
        $this->assertSame(['Nama Saya', '0812', $staff->username, $staff->role_id, true], [$fresh->name, $fresh->phone, $fresh->username, $fresh->role_id, $fresh->is_active]);
        $this->assertDatabaseHas('activity_logs', ['event' => 'profile.updated', 'subject_id' => $staff->id]);
    }

    public function test_changing_own_password_ends_only_own_other_sessions(): void
    {
        $staff = $this->userWithRole(RoleName::Staff);
        DB::table('sessions')->insert([
            ['id' => 'perangkat-lain', 'user_id' => $staff->id, 'payload' => '', 'last_activity' => time()],
            ['id' => 'orang-lain', 'user_id' => $this->owner->id, 'payload' => '', 'last_activity' => time()],
        ]);
        $this->actingAs($staff);
        $payload = ['current_password' => 'password', 'password' => 'rahasia-baru', 'password_confirmation' => 'beda-sekali'];

        $this->send('PUT', route('profile.password'), $payload)->assertStatus(422)->assertJsonValidationErrors('password');
        $this->assertDatabaseHas('sessions', ['id' => 'perangkat-lain']);
        $this->send('PUT', route('profile.password'), ['password_confirmation' => 'rahasia-baru'] + $payload)->assertOk();

        $this->assertTrue(Hash::check('rahasia-baru', $staff->fresh()->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'perangkat-lain']);
        $this->assertDatabaseHas('sessions', ['id' => 'orang-lain']);
        $this->get(route('profile.index'))->assertOk();
        $this->assertStringNotContainsString('rahasia', ActivityLog::query()->where('event', 'profile.password')->sole()->toJson());
    }

    public function test_settings_explain_impact_and_empty_values_return_to_default(): void
    {
        $this->get(route('settings.index'))->assertOk()->assertSee('id="app_name-help"', false)
            ->assertSee('id="stock_reserve-help"', false)->assertSee('id="upload_limit_mb-help"', false);
        $url = route('settings.update');

        $this->send('PUT', $url, ['stock_reserve' => 0, 'upload_limit_mb' => 8, 'app_name' => 'PMS Uji'])->assertOk()
            ->assertJsonPath('data', ['stock_reserve' => 0, 'upload_limit_mb' => 8, 'app_name' => 'PMS Uji']);
        $this->get(route('settings.index'))->assertSee('PMS Uji');
        $this->assertSame(3, ActivityLog::query()->where('event', 'setting.updated')->count());

        $this->send('PUT', $url, ['stock_reserve' => '', 'upload_limit_mb' => '', 'app_name' => 'PMS Uji'])->assertOk()
            ->assertJsonPath('data.stock_reserve', Setting::DEFAULT_STOCK_RESERVE)
            ->assertJsonPath('data.upload_limit_mb', Setting::DEFAULT_UPLOAD_LIMIT_MB);
        $this->assertSame(5, ActivityLog::query()->where('event', 'setting.updated')->count());
    }

    public function test_settings_reject_values_out_of_range(): void
    {
        $valid = ['stock_reserve' => 5, 'upload_limit_mb' => 5, 'app_name' => 'PMS'];

        foreach ([['stock_reserve', -1], ['stock_reserve', 101], ['stock_reserve', 1.5], ['stock_reserve', 'lima'], ['upload_limit_mb', 0], ['upload_limit_mb', 21], ['app_name', str_repeat('a', 101)]] as [$key, $value]) {
            $this->send('PUT', route('settings.update'), [$key => $value] + $valid)->assertStatus(422)->assertJsonValidationErrors($key);
        }

        $this->send('PUT', route('settings.update'), ['app_name' => 'PMS'])->assertStatus(422)->assertJsonValidationErrors(['stock_reserve', 'upload_limit_mb']);
    }
}
