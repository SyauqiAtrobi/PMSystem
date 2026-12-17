<?php

namespace Tests;

use App\Enums\RoleName;
use App\Models\Expense;
use App\Models\ExpenseItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Project;
use App\Models\StockLot;
use App\Models\StockReturn;
use App\Models\User;
use App\Services\FinanceReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;

/**
 * Dasar tes acceptance criteria: data dibuat lewat endpoint yang sama dengan layar.
 * Setiap tes ditutup pemeriksaan `stock:reconcile` dan identitas BR-30.
 */
abstract class ScenarioTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = $this->userWithRole(RoleName::SuperAdmin);
        $this->actingAs($this->owner);
        $this->project = $this->makeProject();
    }

    protected function assertPostConditions(): void
    {
        $this->assertBooksBalance();
    }

    protected function assertBooksBalance(): void
    {
        $this->artisan('stock:reconcile', ['--identity' => true])->assertSuccessful();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function send(string $method, string $url, array $data = []): TestResponse
    {
        return $this->withSubmissionToken()->json($method, $url, $data);
    }

    protected function today(): string
    {
        return now()->toDateString();
    }

    protected function makeProject(string $name = 'Proyek Uji'): Project
    {
        $id = $this->send('POST', route('projects.store'), [
            'name' => $name, 'pic_id' => $this->owner->id, 'start_date' => $this->today(), 'status' => 'berjalan',
        ])->assertCreated()->json('data.id');

        return Project::query()->findOrFail($id);
    }

    protected function addMember(User $user, ?Project $project = null): User
    {
        ($project ?? $this->project)->members()->syncWithoutDetaching([$user->id]);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function orderPayload(array $overrides = []): array
    {
        return $overrides + [
            'project_id' => $this->project->id, 'company_name' => 'PT Uji', 'pic_name' => 'PIC',
            'phone' => '+6281234567890', 'shipping_address' => 'Jakarta',
            'items' => [['name' => 'Kaos', 'qty' => 100, 'unit_price' => '100000']],
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     */
    protected function makeOrder(array $item = [], ?Project $project = null): Order
    {
        $id = $this->send('POST', route('orders.store'), $this->orderPayload([
            'project_id' => ($project ?? $this->project)->id,
            'items' => [$item + ['name' => 'Kaos', 'qty' => 100, 'unit_price' => '100000']],
        ]))->assertCreated()->json('data.id');

        return Order::query()->findOrFail($id);
    }

    protected function makeExpense(int $qty = 105, int $price = 60000, ?OrderItem $orderItem = null, ?int $amount = null, ?Project $project = null): Expense
    {
        $id = $this->send('POST', route('expenses.store'), [
            'project_id' => ($project ?? $this->project)->id, 'expense_date' => $this->today(),
            'amount' => (string) ($amount ?? $qty * $price), 'description' => 'Nota kaos',
            'items' => [[
                'name' => 'Kaos', 'qty' => $qty, 'unit_price' => (string) $price, 'order_item_id' => $orderItem?->id,
            ]],
        ])->assertCreated()->json('data.id');

        return Expense::query()->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    protected function receive(ExpenseItem $item, int $qty, array $extra = []): TestResponse
    {
        return $this->send('POST', route('goods-receipts.store'), $extra + [
            'expense_item_id' => $item->id, 'qty' => $qty, 'received_date' => $this->today(),
        ]);
    }

    /**
     * Lot hasil pembelian yang sudah diterima penuh tanpa terkait item pesanan.
     */
    protected function makeLot(int $qty = 5, int $price = 60000, ?Project $project = null): StockLot
    {
        $item = $this->makeExpense($qty, $price, project: $project)->items->first();
        $this->receive($item, $qty)->assertCreated();

        return $item->fresh()->lot;
    }

    protected function makeGeneralLot(int $qty = 5, int $price = 60000): StockLot
    {
        $lot = $this->makeLot($qty, $price);
        $id = $this->send('POST', route('inventory.transfer'), ['stock_lot_id' => $lot->id, 'qty' => $qty])
            ->assertCreated()->json('data.lot_id');

        return StockLot::query()->findOrFail($id);
    }

    protected function allocate(OrderItem $item, StockLot $lot, int $qty): TestResponse
    {
        return $this->send('POST', route('stock-allocations.store'), [
            'order_item_id' => $item->id, 'stock_lot_id' => $lot->id, 'qty' => $qty,
        ]);
    }

    protected function readyToShip(Order $order): void
    {
        foreach ($order->items as $item) {
            $this->send('PATCH', route('order-items.check', $item), ['checked' => true])->assertOk();
        }

        foreach (['design_approve', 'siap_produksi', 'siap_kirim'] as $status) {
            $this->send('PATCH', route('orders.status', $order), ['status' => $status])->assertOk();
        }
    }

    protected function completeOrder(Order $order): TestResponse
    {
        return $this->send('POST', route('orders.complete', $order));
    }

    /**
     * Simulasi 8.6: jual 100 × Rp100.000, beli dan terima 105 × Rp60.000, pesanan Selesai.
     */
    protected function simulation(): Order
    {
        $order = $this->makeOrder();
        $item = $this->makeExpense(105, 60000, $order->items->first())->items->first();
        $this->receive($item, 105)->assertCreated();
        $this->readyToShip($order);
        $this->completeOrder($order)->assertOk();

        return $order->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function supplierReturn(ExpenseItem $item, int $qty, array $data = []): TestResponse
    {
        return $this->send('POST', route('returns.store'), $data + [
            'type' => 'supplier', 'expense_item_id' => $item->id, 'qty' => $qty, 'resolution' => 'refund',
            'reason' => 'Cacat', 'return_date' => $this->today(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function customerReturn(Order $order, int $qty, string $condition, array $data = []): TestResponse
    {
        return $this->send('POST', route('returns.store'), $data + [
            'type' => 'pelanggan', 'order_item_id' => $order->items->first()->id, 'qty' => $qty,
            'condition' => $condition, 'resolution' => 'refund', 'reason' => 'Salah ukuran', 'return_date' => $this->today(),
        ]);
    }

    protected function findReturn(TestResponse $response): StockReturn
    {
        return StockReturn::query()->findOrFail($response->assertCreated()->json('data.id'));
    }

    protected function addIncome(int $amount, ?Project $project = null): TestResponse
    {
        $category = $this->send('POST', route('financial-categories.store'), [
            'name' => 'Pembayaran '.uniqid(), 'type' => 'masuk',
        ])->assertCreated()->json('data.id');

        return $this->send('POST', route('financial-transactions.store'), [
            'type' => 'masuk', 'category_id' => $category, 'project_id' => $project?->id,
            'transaction_date' => $this->today(), 'amount' => (string) $amount, 'description' => 'Pembayaran pelanggan',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function metrics(?Project $project = null): array
    {
        return $this->getJson(route('project-reports.show', $project ?? $this->project))->assertOk()->json('data.metrics');
    }

    /**
     * @return array<string, float>
     */
    protected function cash(): array
    {
        return app(FinanceReportService::class)->cashSummary();
    }

    /**
     * @param  array<string, int|float|null>  $expected
     */
    protected function assertMetrics(array $expected, ?Project $project = null): void
    {
        $this->assertEquals($expected, array_intersect_key($this->metrics($project), $expected));
    }

    protected function assertLot(StockLot $lot, float|int $onHand, float|int $reserved): void
    {
        $lot = $lot->fresh();
        $this->assertEquals([(float) $onHand, (float) $reserved], [(float) $lot->qty_on_hand, (float) $lot->qty_reserved]);
    }
}
