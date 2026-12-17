<?php

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Models\FinancialCategory;
use App\Models\Order;
use App\Models\Project;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use ReflectionMethod;
use ReflectionNamedType;
use Tests\TestCase;

class FormRequestTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Rute tulis tanpa isian; otorisasinya tetap di controller.
     */
    private const WITHOUT_INPUT = [
        'inventory.transfer-all', 'logout', 'projects.destroy', 'projects.archive', 'projects.complete', 'orders.complete',
        'orders.deliveries.destroy', 'returns.close', 'refunds.cancel', 'stock-allocations.destroy',
        'daily-tasks.destroy', 'attachments.destroy',
    ];

    private function project(User $user): Project
    {
        return Project::query()->create([
            'code' => 'PRJ-UJI', 'name' => 'Proyek Uji', 'pic_id' => $user->id,
            'start_date' => '2026-12-01', 'status' => 'berjalan', 'created_by' => $user->id,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function orderPayload(Project $project): array
    {
        return [
            'project_id' => $project->id, 'invoice_code' => 'INV-1', 'company_name' => 'PT Uji', 'pic_name' => 'PIC',
            'phone' => '+6281234567890', 'shipping_address' => 'Jakarta',
            'items' => [['name' => 'Kaos', 'qty' => 1, 'unit_price' => '100000']],
        ];
    }

    public function test_every_write_route_with_input_uses_a_form_request(): void
    {
        $without = [];

        foreach (Route::getRoutes() as $route) {
            if (array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) === []
                || ! str_starts_with($route->getActionName(), 'App\\')) {
                continue;
            }

            $method = new ReflectionMethod($route->getControllerClass(), $route->getActionMethod());
            $formRequests = array_filter($method->getParameters(), function ($parameter): bool {
                $type = $parameter->getType();

                return $type instanceof ReflectionNamedType && is_subclass_of($type->getName(), FormRequest::class);
            });

            if ($formRequests === []) {
                $without[] = $route->getName();
            }
        }

        $this->assertEqualsCanonicalizing(self::WITHOUT_INPUT, $without);
    }

    public function test_unauthorized_user_gets_403_before_validation(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Staff));

        $routes = [
            'projects.store', 'orders.store', 'expenses.store', 'users.store', 'returns.store', 'refunds.store',
            'inventory.transfer', 'inventory.manual', 'inventory.adjust', 'stock-allocations.store',
            'financial-transactions.store', 'financial-categories.store', 'daily-tasks.store',
        ];

        foreach ($routes as $route) {
            $this->withSubmissionToken()->postJson(route($route), [])->assertForbidden();
        }

        $this->withSubmissionToken()->putJson(route('settings.update'), [])->assertForbidden();
        $this->getJson(route('expenses.data', ['per_page' => 7]))->assertForbidden();
    }

    public function test_list_parameters_are_validated(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Admin));

        $this->getJson(route('projects.data', ['per_page' => 7]))
            ->assertStatus(422)->assertJsonValidationErrors('per_page');
        $this->getJson(route('expenses.data', ['from' => 'kemarin']))
            ->assertStatus(422)->assertJsonValidationErrors('from');

        foreach ([25, 50, 75, 100] as $perPage) {
            $this->getJson(route('projects.data', ['per_page' => $perPage]))
                ->assertOk()->assertJsonPath('data.meta.per_page', $perPage);
        }
    }

    public function test_order_rejects_bad_phone_formatted_rupiah_and_duplicate_invoice(): void
    {
        $admin = $this->userWithRole(RoleName::Admin);
        $payload = $this->orderPayload($this->project($admin));
        $this->actingAs($admin);

        foreach (['abc', ['x']] as $phone) {
            $this->withSubmissionToken()->postJson(route('orders.store'), ['phone' => $phone] + $payload)
                ->assertStatus(422)->assertJsonValidationErrors('phone');
        }

        foreach (['1.500.000', '1.500'] as $price) {
            $items = [['name' => 'Kaos', 'qty' => 1, 'unit_price' => $price]];
            $this->withSubmissionToken()->postJson(route('orders.store'), ['items' => $items] + $payload)
                ->assertStatus(422)->assertJsonValidationErrors('items.0.unit_price');
        }

        $this->withSubmissionToken()->postJson(route('orders.store'), $payload)->assertCreated();
        $this->withSubmissionToken()->postJson(route('orders.store'), $payload)
            ->assertStatus(422)->assertJsonValidationErrors('invoice_code');

        $order = Order::query()->sole();
        $items = [['id' => $order->items->first()->id] + $payload['items'][0]];
        $this->withSubmissionToken()->putJson(route('orders.update', $order), ['items' => $items] + $payload)->assertOk();
    }

    public function test_general_expense_with_project_is_rejected(): void
    {
        $owner = $this->userWithRole(RoleName::SuperAdmin);
        $project = $this->project($owner);
        $category = FinancialCategory::query()->create(['name' => 'Sewa', 'type' => 'keluar', 'is_active' => true]);
        $url = route('financial-transactions.store');
        $payload = [
            'type' => 'keluar', 'category_id' => $category->id, 'transaction_date' => '2026-12-01',
            'amount' => '50000', 'description' => 'Sewa',
        ];
        $this->actingAs($owner);

        $this->withSubmissionToken()->postJson($url, $payload + ['project_id' => $project->id])
            ->assertStatus(422)->assertJsonValidationErrors('project_id');
        $this->withSubmissionToken()->postJson($url, ['type' => 'masuk'] + $payload)
            ->assertStatus(422)->assertJsonValidationErrors('category_id');
        $this->withSubmissionToken()->postJson($url, $payload)->assertCreated();
    }

    public function test_settings_accept_html_form_fields_and_reject_unknown_keys(): void
    {
        $this->actingAs($this->userWithRole(RoleName::SuperAdmin));
        $payload = [
            '_token' => 'x', '_method' => 'PUT', 'stock_reserve' => 7, 'upload_limit_mb' => 5, 'app_name' => 'PMS',
        ];

        $this->withSubmissionToken()->postJson(route('settings.update'), $payload)->assertOk();
        $this->assertSame(7, Setting::stockReserve());
        $this->withSubmissionToken()->postJson(route('settings.update'), $payload + ['asing' => 1])
            ->assertStatus(422)->assertJsonValidationErrors('key');
    }

    public function test_wrong_current_password_is_rejected(): void
    {
        $payload = [
            'current_password' => 'salah', 'password' => 'rahasia-baru', 'password_confirmation' => 'rahasia-baru',
        ];
        $this->actingAs($this->userWithRole(RoleName::Staff));

        $this->withSubmissionToken()->putJson(route('profile.password'), $payload)
            ->assertStatus(422)->assertJsonPath('errors.current_password.0', 'Password lama tidak sesuai.');
        $this->withSubmissionToken()
            ->putJson(route('profile.password'), ['current_password' => 'password'] + $payload)->assertOk();
    }

    public function test_attachment_is_checked_by_content_and_size(): void
    {
        Storage::fake('local');
        $admin = $this->userWithRole(RoleName::Admin);
        $this->actingAs($admin)->withSubmissionToken()
            ->postJson(route('orders.store'), $this->orderPayload($this->project($admin)))->assertCreated();
        $url = route('orders.attachments.store', Order::query()->sole());

        $path = tempnam(sys_get_temp_dir(), 'pms');
        file_put_contents($path, '<?php echo 1;');
        $script = new UploadedFile($path, 'foto.jpg', 'image/jpeg', null, true);
        $this->withSubmissionToken()->postJson($url, ['file' => $script])
            ->assertStatus(422)->assertJsonValidationErrors('file');

        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $large = UploadedFile::fake()->createWithContent('besar.png', $png.str_repeat("\0", 5 * 1024 * 1024));
        $this->withSubmissionToken()->postJson($url, ['file' => $large])
            ->assertStatus(422)->assertJsonValidationErrors('file');

        $small = new UploadedFile($this->pngFile($png), 'ok.png', 'image/png', null, true);
        $this->withSubmissionToken()->postJson($url, ['file' => $small])->assertCreated();
    }

    private function pngFile(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'pms');
        file_put_contents($path, $content);

        return $path;
    }
}
