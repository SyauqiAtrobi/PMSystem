<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\RoleName;
use App\Models\Attachment;
use App\Models\DocumentSequence;
use App\Models\Expense;
use App\Models\ExpenseItem;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\ScenarioTestCase;

class AuthPermissionAcceptanceTest extends ScenarioTestCase
{
    private function png(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('foto.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
        ));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function staffForbidden(): array
    {
        $routes = [
            'users.index' => 'GET', 'users.data' => 'GET', 'users.store' => 'POST', 'settings.index' => 'GET',
            'settings.update' => 'PUT', 'projects.store' => 'POST', 'orders.store' => 'POST',
            'expenses.index' => 'GET', 'expenses.data' => 'GET', 'expenses.store' => 'POST',
            'returns.index' => 'GET', 'returns.data' => 'GET', 'returns.store' => 'POST',
            'refunds.data' => 'GET', 'refunds.store' => 'POST',
            'inventory.index' => 'GET', 'inventory.data' => 'GET', 'inventory.movements' => 'GET',
            'inventory.transfer' => 'POST', 'inventory.manual' => 'POST', 'inventory.adjust' => 'POST',
            'stock-allocations.store' => 'POST', 'financial-reports.index' => 'GET', 'financial-reports.data' => 'GET',
            'financial-reports.summary' => 'GET', 'financial-transactions.store' => 'POST',
            'financial-categories.index' => 'GET', 'financial-categories.store' => 'POST',
            'project-reports.index' => 'GET', 'project-reports.data' => 'GET', 'daily-tasks.store' => 'POST',
        ];

        return collect($routes)->map(fn (string $method, string $route) => [$method, $route])->all();
    }

    #[DataProvider('staffForbidden')]
    public function test_ac_gen_001_staff_without_permission_gets_403_without_data(string $method, string $route): void
    {
        $this->actingAs($this->userWithRole(RoleName::Staff));

        $this->send($method, route($route))->assertForbidden()->assertJsonPath('data', []);
    }

    public function test_ac_gen_001_staff_is_limited_to_own_projects(): void
    {
        $order = $this->makeOrder();
        $item = $this->makeExpense(10, 1000, $order->items->first())->items->first();
        $receiptId = $this->receive($item, 5)->assertCreated()->json('data.id');
        $lot = $item->fresh()->lot;
        $staff = $this->userWithRole(RoleName::Staff);
        $this->actingAs($staff);

        $this->getJson(route('shipments.data'))->assertOk()->assertJsonCount(0, 'data.items');
        $this->getJson(route('shipments.history', $item))->assertForbidden();
        $this->receive($item, 1)->assertForbidden();
        $this->send('PATCH', route('goods-receipts.void', $receiptId), ['reason' => 'Salah'])->assertForbidden();

        $loss = ['qty' => 1, 'incident_date' => $this->today(), 'description' => 'Rusak'];
        $this->send('POST', route('damage-reports.store'), $loss + ['stock_lot_id' => $lot->id])->assertForbidden();
        $this->send('POST', route('damage-reports.store'), $loss + ['project_id' => $this->project->id])->assertForbidden();
        $this->send('POST', route('projects.losses.store', $this->project), $loss)->assertForbidden();

        $this->addMember($staff);
        $this->getJson(route('shipments.data'))->assertOk()->assertJsonCount(1, 'data.items');
        $this->getJson(route('orders.stock', $order))->assertOk()->assertJsonPath('data.lots', []);
        $this->receive($item, 1)->assertCreated();
    }

    public function test_ac_gen_002_invalid_input_returns_422_per_field_and_stores_nothing(): void
    {
        $this->send('POST', route('orders.store'), $this->orderPayload([
            'company_name' => '', 'items' => [['name' => 'Kaos', 'qty' => 0, 'unit_price' => '1000']],
        ]))->assertStatus(422)->assertJsonValidationErrors(['company_name', 'items.0.qty']);

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_ac_gen_004_list_of_250_is_paginated_by_allowed_sizes(): void
    {
        Project::query()->insert(collect(range(1, 249))->map(fn (int $number) => [
            'code' => "UJI-{$number}", 'name' => "Proyek {$number}", 'pic_id' => $this->owner->id,
            'start_date' => $this->today(), 'status' => 'berjalan', 'created_by' => $this->owner->id,
        ])->all());

        $this->getJson(route('projects.data', ['per_page' => 25]))->assertOk()->assertJsonCount(25, 'data.items')
            ->assertJsonPath('data.meta.from', 1)->assertJsonPath('data.meta.to', 25)
            ->assertJsonPath('data.meta.total', 250)->assertJsonPath('data.meta.last_page', 10);

        foreach ([1, 24, 30, 1000] as $perPage) {
            $this->getJson(route('projects.data', ['per_page' => $perPage]))->assertStatus(422);
        }
    }

    public function test_ac_gen_005_failure_midway_is_rolled_back_with_general_message(): void
    {
        config(['app.debug' => false]);
        Log::spy();
        $sequences = DocumentSequence::query()->count();
        ExpenseItem::creating(fn () => throw new RuntimeException('rahasia internal'));

        $response = $this->send('POST', route('expenses.store'), [
            'project_id' => $this->project->id, 'expense_date' => $this->today(), 'amount' => '1000',
            'description' => 'Nota', 'items' => [['name' => 'Kaos', 'qty' => 1, 'unit_price' => '1000']],
        ])->assertStatus(500)->assertJsonPath('message', 'Terjadi kesalahan pada server. Silakan coba lagi.');

        $this->assertStringNotContainsString('rahasia internal', $response->getContent());
        $this->assertStringNotContainsString('trace', $response->getContent());
        $this->assertSame(0, Expense::query()->count());
        $this->assertSame($sequences, DocumentSequence::query()->count());
        Log::shouldHaveReceived('error')->once();
    }

    public function test_ac_auth_001_money_reports_require_their_permission(): void
    {
        $staff = $this->addMember($this->userWithRole(RoleName::Staff));
        $this->actingAs($staff);

        foreach ([
            route('financial-reports.index'), route('financial-reports.data'), route('financial-reports.summary'),
            route('project-reports.index'), route('project-reports.data'), route('project-reports.show', $this->project),
        ] as $url) {
            $this->getJson($url)->assertForbidden()->assertJsonPath('data', []);
        }

        $this->actingAs($this->userWithRole(RoleName::Admin, grant: [Permission::FinanceView, Permission::AmountsView]));
        $this->getJson(route('financial-reports.data'))->assertOk();
        $this->getJson(route('project-reports.data'))->assertForbidden();
    }

    public function test_ac_auth_002_inactive_account_is_rejected_and_running_session_ends(): void
    {
        $staff = $this->userWithRole(RoleName::Staff);
        Auth::logout();
        $this->postJson(route('login.attempt'), ['login' => $staff->username, 'password' => 'password'])->assertOk();
        $this->getJson(route('dashboard.data'))->assertOk();

        $staff->update(['is_active' => false]);
        Auth::forgetGuards();
        $this->getJson(route('dashboard.data'))->assertUnauthorized()
            ->assertJsonPath('message', 'Akun Anda nonaktif. Hubungi Super Admin.');
        $this->assertGuest();

        $this->postJson(route('login.attempt'), ['login' => $staff->username, 'password' => 'password'])
            ->assertStatus(422)->assertJsonPath('errors.login.0', 'Akun Anda nonaktif. Hubungi Super Admin.');
    }

    public function test_ac_auth_003_sixth_attempt_after_five_failures_is_limited(): void
    {
        $staff = $this->userWithRole(RoleName::Staff);
        Auth::logout();

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson(route('login.attempt'), ['login' => $staff->username, 'password' => 'salah'])->assertStatus(422);
        }

        $login = ['login' => $staff->username, 'password' => 'password'];
        $this->postJson(route('login.attempt'), $login)->assertStatus(429);
        $this->travel(61)->seconds();
        $this->postJson(route('login.attempt'), $login)->assertOk();
    }

    public function test_ac_auth_004_order_json_for_staff_has_no_price_fields(): void
    {
        $order = $this->makeOrder(['unit_price' => '77123']);
        $this->makeExpense(100, 61234, $order->items->first());
        $this->actingAs($this->addMember($this->userWithRole(RoleName::Staff)));

        foreach ([
            route('orders.data'), route('orders.stock', $order), route('shipments.data'),
            route('projects.order-items', $this->project),
        ] as $url) {
            $content = $this->getJson($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/price|cost|amount|"total":[^,]*\.|77123|61234|7712300/', $content, $url);
        }

        $this->get(route('orders.show', $order))->assertOk()->assertDontSee('77123')->assertDontSee('77.123');
    }

    public function test_ac_auth_005_last_active_super_admin_cannot_be_removed(): void
    {
        $adminRole = $this->userWithRole(RoleName::Admin)->role_id;
        $profile = ['name' => 'Pemilik', 'username' => 'pemilik', 'email' => 'pemilik@example.test'];

        $this->send('PATCH', route('users.status', $this->owner), ['is_active' => false])->assertStatus(422);
        $this->send('PUT', route('users.update', $this->owner), $profile + ['role_id' => $adminRole])->assertStatus(422);
        $this->assertTrue($this->owner->fresh()->isSuperAdmin() && $this->owner->fresh()->is_active);

        $this->userWithRole(RoleName::SuperAdmin);
        $this->send('PATCH', route('users.status', $this->owner), ['is_active' => false])->assertOk();
    }

    public function test_ac_auth_006_wrong_current_password_is_rejected_on_its_field(): void
    {
        $this->send('PUT', route('profile.password'), [
            'current_password' => 'salah', 'password' => 'rahasia-baru', 'password_confirmation' => 'rahasia-baru',
        ])->assertStatus(422)->assertJsonValidationErrors('current_password');
    }

    public function test_ac_auth_007_username_and_email_login_share_one_failure_limit(): void
    {
        $staff = $this->userWithRole(RoleName::Staff);

        foreach ([strtoupper($staff->username), strtoupper($staff->email)] as $login) {
            Auth::logout();
            $this->postJson(route('login.attempt'), ['login' => $login, 'password' => 'password'])->assertOk();
            $this->assertAuthenticatedAs($staff);
        }

        Auth::logout();

        foreach ([$staff->username, $staff->email, $staff->username, $staff->email, $staff->username] as $login) {
            $this->postJson(route('login.attempt'), ['login' => $login, 'password' => 'salah'])->assertStatus(422);
        }

        $this->postJson(route('login.attempt'), ['login' => $staff->email, 'password' => 'password'])->assertStatus(429);
    }

    public function test_ac_auth_008_taken_or_malformed_username_is_rejected(): void
    {
        $payload = [
            'name' => 'Baru', 'email' => 'baru@example.test', 'password' => 'rahasia-123', 'role_id' => $this->owner->role_id,
        ];

        foreach ([$this->owner->username, 'nama@toko', 'nama toko'] as $username) {
            $this->send('POST', route('users.store'), $payload + ['username' => $username])
                ->assertStatus(422)->assertJsonValidationErrors('username');
        }

        $this->send('POST', route('users.store'), $payload + ['username' => 'nama.toko'])->assertCreated();
        $this->assertSame(2, User::query()->count());
    }

    public function test_ac_file_001_disguised_script_and_oversized_file_are_rejected(): void
    {
        Storage::fake('local');
        $url = route('orders.attachments.store', $this->makeOrder());
        $path = tempnam(sys_get_temp_dir(), 'pms');
        file_put_contents($path, '<?php echo 1;');
        $script = new UploadedFile($path, 'foto.jpg', 'image/jpeg', null, true);
        $large = UploadedFile::fake()->createWithContent('besar.png', $this->png()->getContent().str_repeat("\0", 5 * 1024 * 1024));

        $this->send('POST', $url, ['file' => $script])->assertStatus(422)->assertJsonValidationErrors('file');
        $this->send('POST', $url, ['file' => $large])->assertStatus(422)->assertJsonValidationErrors('file');
        $this->assertDatabaseCount('attachments', 0);
        $this->send('POST', $url, ['file' => $this->png()])->assertCreated();
    }

    public function test_order_attachment_of_type_lainnya_requires_and_stores_a_label(): void
    {
        Storage::fake('local');
        $url = route('orders.attachments.store', $this->makeOrder());

        $this->send('POST', $url, ['file' => $this->png(), 'category' => 'lainnya'])
            ->assertStatus(422)->assertJsonValidationErrors('label');

        $id = $this->send('POST', $url, ['file' => $this->png(), 'category' => 'lainnya', 'label' => ' Surat jalan '])
            ->assertCreated()->json('data.id');
        $this->assertDatabaseHas('attachments', ['id' => $id, 'label' => 'Surat jalan']);

        $spk = $this->send('POST', $url, ['file' => $this->png(), 'category' => 'spk', 'label' => 'diabaikan'])->json('data.id');
        $this->assertDatabaseHas('attachments', ['id' => $spk, 'label' => null]);
    }

    public function test_large_photos_are_resized_and_recompressed(): void
    {
        Storage::fake('local');
        $url = route('orders.attachments.store', $this->makeOrder());

        $canvas = imagecreatetruecolor(3200, 2400);

        for ($i = 0; $i < 400; $i++) {
            imagefilledrectangle($canvas, random_int(0, 3000), random_int(0, 2200), random_int(0, 3200), random_int(0, 2400), imagecolorallocate($canvas, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
        }

        $path = tempnam(sys_get_temp_dir(), 'pms');
        imagejpeg($canvas, $path, 100);
        $original = filesize($path);
        $photo = new UploadedFile($path, 'foto.jpg', 'image/jpeg', null, true);

        $id = $this->send('POST', $url, ['file' => $photo])->assertCreated()->json('data.id');
        $stored = Attachment::query()->findOrFail($id);
        $content = Storage::disk('local')->get($stored->disk_path);
        [$width, $height] = getimagesizefromstring($content);

        $this->assertLessThanOrEqual(1920, max($width, $height));
        $this->assertLessThan($original, strlen($content));
        $this->assertSame(strlen($content), $stored->size);
        $this->assertSame('image/jpeg', $stored->mime);
    }

    public function test_ac_file_002_attachment_follows_parent_access(): void
    {
        Storage::fake('local');
        $spk = $this->send('POST', route('orders.attachments.store', $this->makeOrder()), ['file' => $this->png()])->json('data.id');
        $nota = $this->send('POST', route('expenses.attachments.store', $this->makeExpense()), ['file' => $this->png()])->json('data.id');
        $staff = $this->userWithRole(RoleName::Staff);

        $this->actingAs($staff)->get(route('attachments.show', $spk))->assertForbidden();
        $this->get(route('attachments.download', $spk))->assertForbidden();

        $this->addMember($staff);
        $this->get(route('attachments.show', $spk))->assertOk();
        $this->get(route('attachments.show', $nota))->assertForbidden();

        $this->actingAs($this->userWithRole(RoleName::Admin, revoke: [Permission::AmountsView]))
            ->get(route('attachments.show', $nota))->assertForbidden();
    }
}
