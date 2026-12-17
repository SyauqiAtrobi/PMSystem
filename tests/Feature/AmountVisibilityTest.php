<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\RoleName;
use App\Models\Expense;
use App\Models\LossRecord;
use App\Models\Order;
use App\Models\Project;
use App\Models\User;
use App\Services\LossService;
use App\Services\OrderService;
use App\Services\PurchaseService;
use App\Services\ReturnService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AmountVisibilityTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Angka khas agar kebocoran mudah dicari di isi respons:
     * jual 77.123, beli 61.234 (×2 = 122.468), nota 6.543.210, rincian 6.429.570, biaya langsung 113.640.
     */
    private const SECRETS = '/77[.,]?123|61[.,]?234|122[.,]?468|6[.,]?543[.,]?210|6[.,]?429[.,]?570|113[.,]?640/';

    private const AMOUNT_KEYS = [
        'amount', 'unit_price', 'unit_cost', 'value', 'total', 'items_total',
        'direct_cost', 'credit_amount', 'realized_total', 'shortfall',
    ];

    private Project $project;

    private Order $order;

    private Expense $expense;

    private LossRecord $loss;

    protected function setUp(): void
    {
        parent::setUp();

        $owner = $this->userWithRole(RoleName::SuperAdmin);

        $this->project = Project::query()->create([
            'code' => 'PRJ-UJI', 'name' => 'Proyek Uji', 'pic_id' => $owner->id,
            'start_date' => '2026-12-01', 'status' => 'berjalan', 'created_by' => $owner->id,
        ]);

        $this->order = app(OrderService::class)->create($this->project, [
            'company_name' => 'PT Uji', 'pic_name' => 'PIC', 'phone' => '081234567890', 'shipping_address' => 'Jakarta',
            'items' => [['name' => 'Kaos', 'qty' => 100, 'unit_price' => '77123']],
        ], $owner);

        $this->expense = app(PurchaseService::class)->create($this->project, [
            'expense_date' => '2026-12-01', 'amount' => '6543210', 'description' => 'Nota kaos',
            'items' => [[
                'name' => 'Kaos', 'qty' => 105, 'unit_price' => '61234', 'order_item_id' => $this->order->items->first()->id,
            ]],
        ], $owner);

        $item = $this->expense->items->first();
        app(StockService::class)->receive($item, 105, '2026-12-01', $owner);

        $this->loss = app(LossService::class)->report([
            'stock_lot_id' => $item->fresh()->lot->id, 'qty' => 2, 'description' => 'Sobek',
        ], $owner, true);

        app(ReturnService::class)->createSupplierReturn([
            'expense_item_id' => $item->id, 'qty' => 2, 'reason' => 'Cacat', 'resolution' => 'refund',
        ], $owner);
    }

    private function member(User $user): User
    {
        $this->project->members()->syncWithoutDetaching([$user->id]);

        return $user;
    }

    /**
     * @return array<int, string>
     */
    private function jsonEndpoints(): array
    {
        return [
            route('orders.data'),
            route('orders.stock', $this->order),
            route('shipments.data'),
            route('inventory.data'),
            route('inventory.movements'),
            route('damage-reports.data'),
            route('projects.losses.index', $this->project),
            route('dashboard.data'),
            route('expenses.data'),
            route('returns.data'),
            route('refunds.data'),
        ];
    }

    private function assertNoAmounts(string $content, mixed $data, string $url): void
    {
        $this->assertDoesNotMatchRegularExpression(self::SECRETS, $content, $url);

        $keys = [];
        array_walk_recursive($data, function (mixed $value, int|string $key) use (&$keys): void {
            $keys[] = (string) $key;
        });

        $allowed = $url === route('dashboard.data') ? [] : ['total'];
        $leaked = array_intersect($keys, array_diff(self::AMOUNT_KEYS, $allowed));

        $this->assertSame([], array_values($leaked), $url);
    }

    public function test_staff_json_never_contains_amounts(): void
    {
        $this->actingAs($this->member($this->userWithRole(RoleName::Staff, grant: [Permission::StockView])));

        foreach (array_slice($this->jsonEndpoints(), 0, 8) as $url) {
            $response = $this->getJson($url)->assertOk();
            $this->assertNoAmounts($response->getContent(), $response->json('data'), $url);
            $this->assertNull($response->json('data.money'));
        }

        foreach (array_slice($this->jsonEndpoints(), 8) as $url) {
            $this->getJson($url)->assertForbidden();
        }
    }

    public function test_order_list_row_has_total_only_with_amounts_view(): void
    {
        $this->actingAs($this->member($this->userWithRole(RoleName::Staff)));
        $this->assertArrayNotHasKey('total', $this->getJson(route('orders.data'))->json('data.items.0'));

        $this->actingAs($this->userWithRole(RoleName::Admin));
        $this->assertArrayNotHasKey('total', $this->getJson(route('orders.data'))->json('data.items.0'));

        $this->actingAs($this->userWithRole(RoleName::Finance));
        $this->assertEquals(7712300, $this->getJson(route('orders.data'))->json('data.items.0.total'));
    }

    public function test_every_json_hides_amounts_when_amounts_view_is_revoked(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Admin, revoke: [Permission::AmountsView]));

        foreach ($this->jsonEndpoints() as $url) {
            $response = $this->getJson($url)->assertOk();
            $this->assertNoAmounts($response->getContent(), $response->json('data'), $url);
        }
    }

    public function test_detail_pages_show_amounts_only_with_permission(): void
    {
        $admin = $this->userWithRole(RoleName::Admin, revoke: [Permission::AmountsView]);
        $urls = [
            route('damage-reports.show', $this->loss),
            route('expenses.show', $this->expense),
            route('orders.show', $this->order),
        ];

        foreach ($urls as $url) {
            $content = $this->actingAs($admin)->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression(self::SECRETS, $content, $url);
        }

        $admin->role->permissions()->create(['permission' => Permission::AmountsView->value]);

        foreach ($urls as $url) {
            $content = $this->get($url)->assertOk()->getContent();
            $this->assertMatchesRegularExpression(self::SECRETS, $content, $url);
        }
    }

    public function test_damage_report_page_hides_amount_from_staff(): void
    {
        $this->actingAs($this->member($this->userWithRole(RoleName::Staff)))
            ->get(route('damage-reports.show', $this->loss))
            ->assertOk()
            ->assertSee('Sobek')
            ->assertDontSee('Nilai:')
            ->assertDontSee('122.468');
    }

    public function test_validation_message_does_not_reveal_return_value(): void
    {
        $admin = $this->userWithRole(RoleName::Admin, revoke: [Permission::AmountsView]);

        $response = $this->actingAs($admin)->withSubmissionToken()->postJson(route('returns.store'), [
            'type' => 'supplier', 'expense_item_id' => $this->expense->items->first()->id, 'qty' => 2,
            'resolution' => 'refund', 'credit_amount' => '99999999', 'reason' => 'Cacat', 'return_date' => '2026-12-02',
        ])->assertStatus(422)->assertJsonValidationErrors('credit_amount');

        $this->assertDoesNotMatchRegularExpression(self::SECRETS, $response->getContent());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function moneyReports(): array
    {
        return [
            'keuangan' => ['financial-reports.index'],
            'data keuangan' => ['financial-reports.data'],
            'ringkasan keuangan' => ['financial-reports.summary'],
            'profit' => ['project-reports.index'],
            'data profit' => ['project-reports.data'],
        ];
    }

    #[DataProvider('moneyReports')]
    public function test_money_reports_also_require_amounts_view(string $route): void
    {
        $admin = $this->userWithRole(
            RoleName::Admin,
            grant: [Permission::FinanceView, Permission::ReportsProfit],
            revoke: [Permission::AmountsView],
        );

        $this->actingAs($admin)->getJson(route($route))->assertForbidden();

        $admin->role->permissions()->create(['permission' => Permission::AmountsView->value]);
        $this->getJson(route($route))->assertOk();
    }
}
