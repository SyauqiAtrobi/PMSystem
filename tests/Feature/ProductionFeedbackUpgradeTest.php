<?php

namespace Tests\Feature;

use App\Enums\ExpenseCategory;
use App\Enums\Permission;
use App\Enums\ProjectStatus;
use App\Enums\RoleName;
use App\Models\Expense;
use App\Models\Order;
use App\Models\OrderDelivery;
use App\Models\Project;
use App\Models\Role;
use App\Models\StockLot;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\ScenarioTestCase;

class ProductionFeedbackUpgradeTest extends ScenarioTestCase
{
    public function test_points_1_and_13_roles_and_access_matrix(): void
    {
        $this->seed(DatabaseSeeder::class);

        foreach (RoleName::cases() as $roleName) {
            $this->assertDatabaseHas('roles', ['name' => $roleName->value]);
        }

        $owner = $this->userWithRole(RoleName::Owner);
        $finance = $this->userWithRole(RoleName::Finance);
        $purchase = $this->userWithRole(RoleName::Purchase);
        $admin = $this->userWithRole(RoleName::Admin);

        // Owner & Finance can see profit & amounts
        $this->assertTrue($owner->hasPermission(Permission::AmountsView));
        $this->assertTrue($owner->hasPermission(Permission::ReportsProfit));
        $this->assertTrue($finance->hasPermission(Permission::AmountsView));
        $this->assertTrue($finance->hasPermission(Permission::ReportsProfit));

        // Purchase can see purchase amounts, NOT profit
        $this->assertTrue($purchase->hasPermission(Permission::AmountsView));
        $this->assertTrue($purchase->hasPermission(Permission::ExpensesManage));
        $this->assertFalse($purchase->hasPermission(Permission::ReportsProfit));

        // Admin can view operational modules, CANNOT see amounts or profit
        $this->assertTrue($admin->hasPermission(Permission::ProjectsView));
        $this->assertTrue($admin->hasPermission(Permission::OrdersView));
        $this->assertTrue($admin->hasPermission(Permission::ExpensesManage));
        $this->assertFalse($admin->hasPermission(Permission::AmountsView));
        $this->assertFalse($admin->hasPermission(Permission::ReportsProfit));

        $this->actingAs($admin)->getJson(route('project-reports.data'))->assertForbidden();
        $this->actingAs($purchase)->getJson(route('project-reports.data'))->assertForbidden();
        $this->actingAs($finance)->getJson(route('project-reports.data'))->assertOk();
        $this->actingAs($owner)->getJson(route('project-reports.data'))->assertOk();
    }

    public function test_point_2_create_user_without_email_using_whatsapp_and_telegram(): void
    {
        $this->seed(DatabaseSeeder::class);
        $adminRole = Role::query()->where('name', RoleName::Admin->value)->firstOrFail();

        $this->send('POST', route('users.store'), [
            'name' => 'Admin Operasional',
            'username' => 'admin.ops',
            'email' => '',
            'phone' => '+6281234567890',
            'telegram_username' => '@admin_ops_tele',
            'role_id' => $adminRole->id,
            'password' => 'rahasia-123',
        ])->assertCreated();

        $created = User::query()->where('username', 'admin.ops')->firstOrFail();
        $this->assertNull($created->email);
        $this->assertSame('+6281234567890', $created->phone);
        $this->assertSame('admin_ops_tele', $created->telegram_username);
    }

    public function test_point_3_multiple_spk_files_can_be_uploaded_at_once(): void
    {
        Storage::fake('local');
        $order = $this->makeOrder();

        $pngData = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $file1 = UploadedFile::fake()->createWithContent('spk-1.png', $pngData);
        $file2 = UploadedFile::fake()->createWithContent('spk-2.png', $pngData);

        $this->send('POST', route('orders.attachments.store', $order), [
            'category' => 'spk',
            'files' => [$file1, $file2],
        ])->assertCreated()->assertJsonPath('data.count', 2);

        $this->assertDatabaseCount('attachments', 2);
    }

    public function test_point_4_dashboard_board_returns_calendar_project_kanban_sorted_by_deadline_and_status_kanban(): void
    {
        $later = Project::query()->create([
            'code' => 'PRJ-LATER', 'name' => 'Proyek Nanti', 'pic_id' => $this->owner->id,
            'start_date' => $this->today(), 'target_date' => now()->addDays(15)->toDateString(),
            'status' => ProjectStatus::Berjalan, 'created_by' => $this->owner->id,
        ]);
        $sooner = Project::query()->create([
            'code' => 'PRJ-SOON', 'name' => 'Proyek Dekat', 'pic_id' => $this->owner->id,
            'start_date' => $this->today(), 'target_date' => now()->addDays(2)->toDateString(),
            'status' => ProjectStatus::Berjalan, 'created_by' => $this->owner->id,
        ]);
        $this->makeOrder(['qty' => 25], $sooner);
        $this->makeOrder(['qty' => 10], $later);

        $data = $this->getJson(route('dashboard.board', ['month' => now()->addDays(2)->format('Y-m')]))
            ->assertOk()
            ->json('data');

        $kanbanNames = array_column($data['projects_kanban'], 'name');
        $this->assertLessThan(array_search('Proyek Nanti', $kanbanNames, true), array_search('Proyek Dekat', $kanbanNames, true));
        $this->assertNotEmpty($data['status_kanban']);
        $this->assertNotEmpty($data['calendar']);
    }

    public function test_points_5_6_7_10_16_17_18_expenses_decimals_categories_multi_project_dp_and_nominal_search(): void
    {
        $projectB = $this->makeProject('Proyek Kedua');

        // 1. Decimal qty (3,5 kg), auto grand total (items + ongkir - diskon), DP 50%, multi-project!
        $res = $this->send('POST', route('expenses.store'), [
            'category' => ExpenseCategory::MultiProyek->value,
            'expense_date' => $this->today(),
            'description' => 'Pembelian bahan 2 proyek',
            'shipping_cost' => '20000',
            'discount_amount' => '10000',
            'dp_percentage' => '50',
            'items' => [
                ['project_id' => $this->project->id, 'name' => 'Tinta Sablon', 'qty' => '3,5', 'unit' => 'kg', 'unit_price' => '100000'],
                ['project_id' => $projectB->id, 'name' => 'Kertas Sublim', 'qty' => '2,5', 'unit' => 'roll', 'unit_price' => '40000'],
            ],
        ])->assertCreated();

        $expense = Expense::query()->with('items')->findOrFail($res->json('data.id'));
        // items = 350.000 + 100.000 = 450.000; + 20.000 ongkir - 10.000 diskon = 460.000
        $this->assertEquals(460000.0, (float) $expense->amount);
        $this->assertEquals(230000.0, (float) $expense->dp_amount);
        $this->assertEquals(3.5, (float) $expense->items->firstWhere('name', 'Tinta Sablon')->qty);

        // 2. Non-project expense (Keperluan Kantor / Stok / R&D)
        $this->send('POST', route('expenses.store'), [
            'category' => ExpenseCategory::Kantor->value,
            'expense_date' => $this->today(),
            'amount' => '175000',
            'description' => 'Beli ATK kantor',
        ])->assertCreated();

        // 3. Search by nominal (Point 17)
        $this->getJson(route('expenses.data', ['search' => '460.000']))
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $expense->id);
    }

    public function test_points_8_and_12_and_image_6_order_optional_unit_price_package_tax_deliveries_and_printing(): void
    {
        $project = Project::query()->create([
            'code' => 'PRJ-NEW', 'name' => 'Proyek Baru', 'pic_id' => $this->owner->id,
            'start_date' => $this->today(), 'status' => ProjectStatus::BelumDimulai, 'created_by' => $this->owner->id,
        ]);

        // Unit price omitted, package price + qty + ongkir + tax + payment terms + physical invoice + bupot + courier
        $res = $this->send('POST', route('orders.store'), [
            'project_id' => $project->id,
            'company_name' => 'PT Paket Lengkap',
            'pic_name' => 'Budi',
            'phone' => '081234567890',
            'shipping_address' => 'Jl. Sudirman No. 1',
            'courier_option' => 'Lalamove',
            'physical_invoice_required' => true,
            'physical_invoice_sent' => false,
            'issue_bupot' => true,
            'package_price' => '500000',
            'package_qty' => '2',
            'shipping_cost' => '100000',
            'tax_percent' => '11',
            'payment_terms' => 'DP 50%',
            'items' => [
                ['name' => 'Tumbler Custom', 'qty' => '10', 'unit' => 'pcs'],
            ],
        ])->assertCreated();

        $order = Order::query()->findOrFail($res->json('data.id'));
        // goods = 1.000.000, shipping = 100.000, subtotal = 1.100.000, tax 11% = 121.000, grand = 1.221.000
        $this->assertEquals(1000000.0, $order->goodsTotal());
        $this->assertEquals(121000.0, (float) $order->tax_amount);
        $this->assertEquals(1221000.0, $order->total());
        $this->assertTrue($order->physical_invoice_required);
        $this->assertTrue($order->issue_bupot);
        $this->assertSame('DP 50%', $order->payment_terms);
        // Point 14: Project auto-transitions from BelumDimulai -> Berjalan
        $this->assertSame(ProjectStatus::Berjalan, $project->fresh()->status);

        // Multi deliveries (Image 6 & Point 15)
        $this->send('POST', route('orders.deliveries.store', $order), [
            'courier_name' => 'Lalamove',
            'tracking_number' => 'https://track.example/1',
            'shipped_date' => $this->today(),
            'customer_shipping_cost' => '50000',
            'actual_shipping_cost' => '40000',
        ])->assertCreated();

        $this->send('POST', route('orders.deliveries.store', $order), [
            'courier_name' => 'JNE Cargo',
            'tracking_number' => 'JNE123456',
            'shipped_date' => $this->today(),
            'customer_shipping_cost' => '50000',
            'actual_shipping_cost' => '35000',
        ])->assertCreated();

        $this->assertSame(2, OrderDelivery::query()->where('order_id', $order->id)->count());

        // Printing SPK + Shipping Label (Point 12)
        $this->get(route('orders.print.spk', $order))->assertOk()->assertSee('Surat Perintah Kerja (SPK)')->assertDontSee('1.221.000');
        $this->get(route('orders.print.label', $order))->assertOk()->assertSee('PT Paket Lengkap')->assertSee('JNE123456');
        $this->get(route('orders.print.labels', ['ids' => $order->id]))->assertOk()->assertSee('PT Paket Lengkap');
    }

    public function test_points_9_and_11_shipments_edit_bulk_receive_and_stock_sku_category_without_reason(): void
    {
        $expense = $this->makeExpense(10, 5000);
        $item = $expense->items->first();

        // Receive 4, then edit receipt to 6
        $receiptId = $this->receive($item, 4)->assertCreated()->json('data.id');
        $this->send('PUT', route('goods-receipts.update', $receiptId), [
            'qty' => '6,5',
            'received_date' => $this->today(),
            'notes' => 'Revisi timbang ulang',
        ])->assertOk();
        $this->assertEquals(6.5, $item->fresh()->receivedQty());

        // Bulk receive remaining (3.5)
        $this->send('POST', route('shipments.bulk-receive'), ['ids' => [$item->id]])
            ->assertOk()
            ->assertJsonPath('data.processed', 1);
        $this->assertEquals(10.0, $item->fresh()->receivedQty());

        // Stock manual with SKU, Category, Satuan, NO reason required (Point 11)
        $this->send('POST', route('inventory.manual'), [
            'name' => 'Box Hardcover Hitam',
            'sku' => 'BOX-HC-001',
            'category' => 'Packaging',
            'qty' => '12,5',
            'unit' => 'box',
            'unit_cost' => '15000',
            'notes' => 'Stok awal gudang',
        ])->assertCreated();

        $lot = StockLot::query()->where('sku', 'BOX-HC-001')->firstOrFail();
        $this->assertSame('Packaging', $lot->category);
        $this->assertEquals(12.5, (float) $lot->qty_on_hand);
    }

    public function test_points_14_and_15_profit_shows_active_order_revenue_breakdown_and_delivery_margin(): void
    {
        // Active (not yet completed!) order with goods 1.000.000, ongkir 150.000, tax 11% (126.500)
        $res = $this->send('POST', route('orders.store'), [
            'project_id' => $this->project->id,
            'company_name' => 'PT Profit Uji',
            'pic_name' => 'Ani',
            'phone' => '081234567890',
            'shipping_address' => 'Bandung',
            'package_price' => '1000000',
            'package_qty' => '1',
            'shipping_cost' => '150000',
            'tax_percent' => '11',
            'items' => [['name' => 'Hampers', 'qty' => '10', 'unit' => 'set']],
        ])->assertCreated();
        $order = Order::query()->findOrFail($res->json('data.id'));

        // Purchase expense: 600.000 items + 30.000 supplier shipping = 630.000
        $this->send('POST', route('expenses.store'), [
            'project_id' => $this->project->id,
            'category' => ExpenseCategory::Proyek->value,
            'expense_date' => $this->today(),
            'shipping_cost' => '30000',
            'description' => 'Beli hampers',
            'items' => [['name' => 'Hampers', 'qty' => '10', 'unit' => 'set', 'unit_price' => '60000']],
        ])->assertCreated();

        // Multi-delivery to client: 60.000 + 40.000 = 100.000 actual courier cost
        $this->send('POST', route('orders.deliveries.store', $order), [
            'courier_name' => 'Kurir A', 'shipped_date' => $this->today(), 'actual_shipping_cost' => '60000',
        ])->assertCreated();
        $this->send('POST', route('orders.deliveries.store', $order), [
            'courier_name' => 'Kurir B', 'shipped_date' => $this->today(), 'actual_shipping_cost' => '40000',
        ])->assertCreated();

        $metrics = $this->metrics($this->project);
        // Breakdown pendapatan:
        $this->assertEquals(1000000.0, $metrics['goods_revenue']);
        $this->assertEquals(150000.0, $metrics['shipping_revenue']);
        $this->assertEquals(126500.0, $metrics['tax_revenue']);
        // Pengeluaran barang + ongkir supplier = 630.000 -> Profit barang = 370.000
        $this->assertEquals(630000.0, $metrics['purchase_cost']);
        $this->assertEquals(370000.0, $metrics['goods_profit']);
        // Selisih ongkir client: 150.000 - 100.000 = 50.000
        $this->assertEquals(100000.0, $metrics['client_shipping_actual']);
        $this->assertEquals(50000.0, $metrics['shipping_profit']);
        // Hasil proyek = 370.000 + 50.000 = 420.000
        $this->assertEquals(420000.0, $metrics['project_result']);
    }

    public function test_point_19_order_code_can_be_edited_and_rejects_duplicates(): void
    {
        $first = $this->makeOrder();
        $second = $this->makeOrder();

        $this->assertStringStartsWith('ORD-', $first->code);

        // Edit page displays editable code input
        $this->get(route('orders.show', $first))
            ->assertOk()
            ->assertSee('name="code"', false)
            ->assertSee($first->code);

        // Update auto-generated ORD code to custom GT code
        $payload = $this->orderPayload(['code' => 'GT-0001699']);
        unset($payload['items']);

        $this->send('PUT', route('orders.update', $first), $payload)
            ->assertOk()
            ->assertJsonPath('data.code', 'GT-0001699');

        $this->assertSame('GT-0001699', $first->fresh()->code);

        // Duplicate code is rejected cleanly
        $dupPayload = $this->orderPayload(['code' => 'GT-0001699']);
        unset($dupPayload['items']);

        $this->send('PUT', route('orders.update', $second), $dupPayload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');
    }
}
