<?php

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\StockLot;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;
use Tests\ScenarioTestCase;

class ProjectOrderAcceptanceTest extends ScenarioTestCase
{
    public function test_ac_project_001_admin_saves_project_with_unique_code(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Admin));
        $second = $this->makeProject('Proyek Kedua');

        $this->assertNotSame($this->project->code, $second->code);
        $this->getJson(route('projects.data'))->assertOk()->assertJsonPath('data.items.0.name', 'Proyek Kedua');
    }

    public function test_ac_project_002_project_with_order_cannot_be_deleted(): void
    {
        $this->makeOrder();

        $response = $this->send('DELETE', route('projects.destroy', $this->project))->assertStatus(422);
        $this->assertStringContainsString('Arsipkan', $response->json('message'));
        $this->assertModelExists($this->project);

        $this->send('PATCH', route('projects.archive', $this->project))->assertOk();
        $this->assertNotNull($this->project->fresh()->archived_at);
    }

    public function test_ac_project_003_undelivered_goods_block_completion_with_list(): void
    {
        $item = $this->makeExpense(5)->items->first();

        $barriers = $this->send('POST', route('projects.complete', $this->project))
            ->assertStatus(422)->json('errors.project');
        $this->assertSame(['1 baris pembelian belum diterima lengkap.'], $barriers);

        $this->receive($item, 5)->assertCreated();
        $barriers = $this->send('POST', route('projects.complete', $this->project))->assertStatus(422)->json('errors.project');
        $this->assertSame(['5 unit stok proyek belum dipindah ke stok umum.'], $barriers);

        $this->send('POST', route('inventory.transfer'), ['stock_lot_id' => $item->fresh()->lot->id, 'qty' => 5])->assertCreated();
        $this->send('POST', route('projects.complete', $this->project))->assertOk();
    }

    public function test_ac_project_004_completed_project_rejects_expense_but_accepts_income(): void
    {
        $this->send('POST', route('projects.complete', $this->project))->assertOk();

        $this->send('POST', route('expenses.store'), [
            'project_id' => $this->project->id, 'expense_date' => $this->today(), 'amount' => '1000', 'description' => 'Nota',
        ])->assertStatus(422);
        $this->assertDatabaseCount('expenses', 0);

        $this->addIncome(5000000, $this->project)->assertCreated();
        $this->assertEquals(5000000, $this->metrics()['actual_in']);
    }

    public function test_ac_project_005_staff_outside_project_gets_403_and_empty_list(): void
    {
        $order = $this->makeOrder();
        $staff = $this->userWithRole(RoleName::Staff);
        $this->actingAs($staff);

        $this->get(route('projects.show', $this->project))->assertForbidden();
        $this->get(route('orders.show', $order))->assertForbidden();
        $this->getJson(route('projects.data'))->assertOk()->assertJsonCount(0, 'data.items');
        $this->getJson(route('orders.data'))->assertOk()->assertJsonCount(0, 'data.items');

        $this->addMember($staff);
        $this->get(route('projects.show', $this->project))->assertOk();
        $this->getJson(route('projects.data'))->assertJsonCount(1, 'data.items');
    }

    public function test_ac_complaint_001_complaint_is_recorded_then_resolved(): void
    {
        $id = $this->send('POST', route('projects.complaints.store', $this->project), [
            'complaint_date' => $this->today(), 'description' => 'Jahitan lepas',
        ])->assertCreated()->json('data.id');

        $blocked = $this->send('POST', route('projects.complete', $this->project))->assertStatus(422)->json('errors.project');
        $this->assertSame(['1 komplain belum selesai.'], $blocked);
        $this->get(route('projects.show', $this->project))->assertViewHas('counts', fn (array $counts) => $counts['complaints'] === 1);

        $this->send('PUT', route('complaints.update', $id), ['status' => 'selesai'])
            ->assertStatus(422)->assertJsonValidationErrors('resolution');
        $this->send('PUT', route('complaints.update', $id), ['status' => 'selesai', 'resolution' => 'Dijahit ulang'])->assertOk();

        $this->getJson(route('projects.complaints.index', $this->project))
            ->assertJsonPath('data.items.0.status', 'selesai')->assertJsonPath('data.items.0.resolution', 'Dijahit ulang');
        $this->send('POST', route('projects.complete', $this->project))->assertOk();
    }

    public function test_ac_order_001_total_is_calculated_by_server(): void
    {
        $this->send('POST', route('orders.store'), $this->orderPayload([
            'total' => 1, 'items' => [['name' => 'Kaos', 'qty' => 100, 'unit_price' => '100000', 'subtotal' => 1]],
        ]))->assertCreated();

        $this->getJson(route('orders.data'))->assertJsonPath('data.items.0.total', 10000000);
    }

    public function test_ac_order_002_phone_is_stored_as_e164_or_rejected(): void
    {
        $this->send('POST', route('orders.store'), $this->orderPayload(['phone' => 'abc']))
            ->assertStatus(422)->assertJsonValidationErrors('phone');
        $this->send('POST', route('orders.store'), $this->orderPayload(['phone' => '+6281234567890']))->assertCreated();
        $this->assertSame('+6281234567890', Order::query()->sole()->phone);
    }

    public function test_ac_order_003_unchecked_or_under_allocated_item_blocks_completion(): void
    {
        $order = $this->makeOrder(['name' => 'Kaos Biru', 'qty' => 10]);
        $lot = $this->makeLot(10);
        $this->allocate($order->items->first(), $lot, 9)->assertCreated();
        $this->readyToShip($order);

        $errors = $this->completeOrder($order)->assertStatus(422)->json('errors.order');
        $this->assertSame(['Item "Kaos Biru" baru teralokasi 9 dari 10.'], $errors);

        $this->allocate($order->items->first(), $lot, 1)->assertCreated();
        $this->send('PATCH', route('order-items.check', $order->items->first()), ['checked' => false])->assertOk();
        $errors = $this->completeOrder($order)->assertStatus(422)->json('errors.order');
        $this->assertSame(['Item "Kaos Biru" belum dicentang.'], $errors);
        $this->assertLot($lot, 10, 10);
    }

    public function test_ac_order_004_cancelling_order_releases_allocation(): void
    {
        $order = $this->makeOrder(['qty' => 3]);
        $lot = $this->makeLot(5);
        $this->allocate($order->items->first(), $lot, 3)->assertCreated()->assertJsonPath('data.available', 2);

        $this->send('POST', route('orders.cancel', $order), ['reason' => 'Batal pesan'])->assertOk();

        $this->assertLot($lot, 5, 0);
        $log = ActivityLog::query()->where('event', 'order.cancelled')->sole();
        $this->assertSame([$order->id, $this->owner->id, 'Batal pesan'], [$log->subject_id, $log->user_id, $log->changes['reason']]);
    }

    public function test_ac_order_005_reopened_and_recompleted_order_counts_once(): void
    {
        $this->travelTo(now()->subDays(3));
        $order = $this->simulation();
        $issueDate = $this->today();
        $this->travelBack();

        $expected = ['revenue' => 10000000, 'hpp' => 6000000, 'gross_profit' => 3700000];

        foreach ([1, 2] as $round) {
            $this->send('POST', route('orders.reopen', $order), ['reason' => 'Koreksi'])->assertOk();
            $this->assertMetrics(['revenue' => 10000000, 'hpp' => 0]);
            $this->assertBooksBalance();

            if ($round === 1) {
                $reversal = StockMovement::query()->where('type', 'reversal')->sole();
                $this->assertSame($issueDate, $reversal->occurred_on->toDateString());
            }

            $this->completeOrder($order)->assertOk();
            $this->assertMetrics($expected);
        }
    }

    public function test_ac_order_005_order_with_customer_return_cannot_be_reopened(): void
    {
        $order = $this->simulation();
        $return = $this->findReturn($this->customerReturn($order, 10, 'layak_stok'));
        $this->send('POST', route('orders.reopen', $order), ['reason' => 'Koreksi'])->assertStatus(422);

        $this->send('PATCH', route('refunds.realize', $return->refunds->first()), ['realized_date' => $this->today()])->assertOk();
        $this->send('PATCH', route('returns.close', $return))->assertOk();
        $this->send('POST', route('orders.reopen', $order), ['reason' => 'Koreksi'])->assertStatus(422);
    }

    public function test_ac_order_006_reducing_item_qty_releases_only_the_excess(): void
    {
        $order = $this->makeOrder();
        $lot = $this->makeLot(100);
        $item = $order->items->first();
        $this->allocate($item, $lot, 100)->assertCreated();

        $this->send('PUT', route('orders.update', $order), $this->orderPayload([
            'items' => [['id' => $item->id, 'name' => 'Kaos', 'qty' => 90, 'unit_price' => '100000']],
        ]))->assertOk();

        $this->assertLot($lot, 100, 90);
        $this->assertEquals(90.0, $item->fresh()->allocatedQty());
    }

    public function test_ac_order_007_used_order_or_invoice_code_is_rejected(): void
    {
        $payload = $this->orderPayload(['code' => 'ORD-A', 'invoice_code' => 'INV-A']);
        $this->send('POST', route('orders.store'), $payload)->assertCreated();
        $this->assertSame('ORD-A', Order::query()->sole()->code);

        $this->send('POST', route('orders.store'), $payload)
            ->assertStatus(422)->assertJsonValidationErrors(['code', 'invoice_code']);
    }

    public function test_ac_order_008_checklist_records_actor_time_and_progress(): void
    {
        $item = $this->makeOrder()->items->first();
        $staff = $this->addMember($this->userWithRole(RoleName::Staff));
        $this->freezeSecond();

        $this->actingAs($staff);
        $this->send('PATCH', route('order-items.check', $item), ['checked' => true])->assertOk();

        $this->assertSame($staff->id, $item->fresh()->checked_by);
        $this->assertEquals(now(), $item->fresh()->checked_at);
        $this->getJson(route('projects.data'))->assertJsonPath('data.items.0.progress', 100);
    }

    public function test_br_009_completed_order_must_be_reopened_before_editing(): void
    {
        $order = $this->simulation();
        $payload = $this->orderPayload(['items' => [
            ['id' => $order->items->first()->id, 'name' => 'Kaos', 'qty' => 200, 'unit_price' => '100000'],
        ]]);

        $this->send('PUT', route('orders.update', $order), $payload)->assertStatus(422)->assertJsonValidationErrors('order');
        $this->assertMetrics(['revenue' => 10000000]);

        $this->send('POST', route('orders.reopen', $order), ['reason' => 'Koreksi'])->assertOk();
        $this->send('PUT', route('orders.update', $order), $payload)->assertOk();
    }

    public function test_br_002_locked_project_rejects_every_write_except_income(): void
    {
        $order = $this->simulation();
        $open = $this->makeOrder(['qty' => 5]);
        $lot = StockLot::query()->sole();
        $allocation = $this->allocate($open->items->first(), $lot, 1)->assertCreated()->json('data.id');
        $expense = $this->makeExpense(10);
        $item = $expense->items->first();
        $receipt = $this->receive($item, 5)->assertCreated()->json('data.id');
        $return = $this->findReturn($this->supplierReturn($item, 1));
        $refund = $return->refunds->first();
        $damage = ['qty' => 1, 'incident_date' => $this->today(), 'description' => 'Sobek', 'stock_lot_id' => $lot->id];
        $loss = $this->send('POST', route('damage-reports.store'), $damage)->assertCreated()->json('data.id');
        $complaint = ['complaint_date' => $this->today(), 'description' => 'Lepas'];
        $complaintId = $this->send('POST', route('projects.complaints.store', $this->project), $complaint)->json('data.id');
        $general = $this->makeGeneralLot(5);
        $manual = ['name' => 'Kancing', 'unit' => 'pcs', 'qty' => 1, 'unit_cost' => '500', 'reason' => 'Awal'];
        $unreceived = $this->makeExpense(1);
        $this->project->update(['status' => 'selesai']);

        $reason = ['reason' => 'Uji'];
        $tables = ['orders', 'order_items', 'expenses', 'goods_receipts', 'stock_lots', 'stock_allocations', 'stock_movements', 'returns', 'refunds', 'loss_records', 'complaints'];
        $snapshot = fn () => array_map(fn (string $table) => DB::table($table)->orderBy('id')->get()->toJson(), $tables);
        $before = $snapshot();

        foreach ([
            ['POST', route('orders.store'), $this->orderPayload()],
            ['PUT', route('orders.update', $open), $this->orderPayload()],
            ['PATCH', route('orders.status', $open), ['status' => 'design_approve']],
            ['PATCH', route('order-items.check', $open->items->first()), ['checked' => true]],
            ['POST', route('orders.complete', $open), []],
            ['POST', route('orders.reopen', $order), $reason],
            ['POST', route('orders.cancel', $open), $reason],
            ['POST', route('expenses.store'), ['project_id' => $this->project->id, 'expense_date' => $this->today(), 'amount' => '1', 'description' => 'x']],
            ['PUT', route('expenses.update', $expense), ['expense_date' => $this->today(), 'amount' => '900000', 'description' => 'x']],
            ['PATCH', route('expenses.void', $unreceived), $reason],
            ['POST', route('goods-receipts.store'), ['expense_item_id' => $item->id, 'qty' => 1, 'received_date' => $this->today()]],
            ['PATCH', route('goods-receipts.void', $receipt), $reason],
            ['POST', route('returns.store'), ['type' => 'supplier', 'expense_item_id' => $item->id, 'qty' => 1, 'resolution' => 'refund', 'reason' => 'x', 'return_date' => $this->today()]],
            ['POST', route('returns.store'), ['type' => 'pelanggan', 'order_item_id' => $order->items->first()->id, 'qty' => 1, 'condition' => 'rusak', 'resolution' => 'refund', 'reason' => 'x', 'return_date' => $this->today()]],
            ['PATCH', route('returns.close', $return), []],
            ['PATCH', route('returns.cancel', $return), $reason],
            ['POST', route('refunds.store'), ['project_id' => $this->project->id, 'kind' => 'kompensasi', 'amount' => '1000']],
            ['PATCH', route('refunds.realize', $refund), ['realized_date' => $this->today()]],
            ['PATCH', route('refunds.cancel', $refund), []],
            ['POST', route('inventory.transfer'), ['stock_lot_id' => $lot->id, 'qty' => 1]],
            ['POST', route('inventory.transfer-all', $this->project), []],
            ['POST', route('inventory.manual'), $manual + ['project_id' => $this->project->id]],
            ['POST', route('inventory.adjust'), $reason + ['stock_lot_id' => $lot->id, 'delta' => -1]],
            ['POST', route('stock-allocations.store'), ['order_item_id' => $open->items->first()->id, 'stock_lot_id' => $general->id, 'qty' => 1]],
            ['DELETE', route('stock-allocations.destroy', $allocation), []],
            ['POST', route('damage-reports.store'), $damage],
            ['POST', route('projects.losses.store', $this->project), $damage],
            ['PUT', route('losses.update', $loss), ['description' => 'x']],
            ['PATCH', route('losses.verify', $loss), []],
            ['PATCH', route('losses.reject', $loss), $reason],
            ['PATCH', route('losses.void', $loss), $reason],
            ['POST', route('projects.complaints.store', $this->project), $complaint],
            ['PUT', route('complaints.update', $complaintId), ['status' => 'ditangani']],
        ] as [$method, $url, $data]) {
            $response = $this->send($method, $url, $data);
            $rejected = $response->status() === 403 || $response->json('errors.project') !== null;
            $this->assertTrue($rejected, "{$method} {$url}: {$response->status()} {$response->getContent()}");
            $this->assertSame($before, $snapshot(), "{$method} {$url}");
        }

        $this->send('POST', route('inventory.manual'), $manual)->assertCreated();
        $this->addIncome(1000, $this->project)->assertCreated();
        $this->send('POST', route('projects.reopen', $this->project), $reason)->assertOk();
        $this->receive($item, 1)->assertCreated();
    }
}
