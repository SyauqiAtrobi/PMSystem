<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\RoleName;
use App\Models\LossRecord;
use App\Models\StockLot;
use App\Models\StockMovement;
use Tests\ScenarioTestCase;

class ExpenseStockAcceptanceTest extends ScenarioTestCase
{
    public function test_ac_expense_001_expense_is_stored_once_and_appears_in_finance(): void
    {
        $expense = $this->makeExpense(1, 1000000);

        $this->assertSame($this->project->id, $expense->project_id);
        $this->assertEquals(1000000, $this->metrics()['actual_out']);
        $this->getJson(route('financial-reports.data'))->assertOk()->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.code', $expense->code);
    }

    public function test_ac_expense_002_difference_becomes_direct_cost(): void
    {
        $this->makeExpense(105, 60000, amount: 6350000);

        $this->getJson(route('expenses.data'))->assertJsonPath('data.items.0.direct_cost', 50000);
        $this->assertMetrics(['direct_cost' => 6350000, 'purchase_cost' => 6350000]);
    }

    public function test_ac_expense_003_items_above_amount_are_rejected(): void
    {
        $this->send('POST', route('expenses.store'), [
            'project_id' => $this->project->id, 'expense_date' => $this->today(), 'amount' => '6299999',
            'description' => 'Nota', 'items' => [['name' => 'Kaos', 'qty' => 105, 'unit_price' => '60000']],
        ])->assertStatus(422)->assertJsonValidationErrors('items');

        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_ac_expense_004_suggestion_is_need_plus_reserve_and_can_be_changed(): void
    {
        $item = $this->makeOrder()->items->first();

        $this->getJson(route('order-items.suggestion', $item))->assertOk()->assertJsonPath('data.suggested', 105);
        $this->assertEquals(120.0, $this->makeExpense(120, 1000, $item)->items->first()->qty);
    }

    public function test_ac_expense_005_expense_with_active_receipt_cannot_be_voided(): void
    {
        $expense = $this->makeExpense(5);
        $receipt = $this->receive($expense->items->first(), 2)->assertCreated()->json('data.id');

        $this->send('PATCH', route('expenses.void', $expense), ['reason' => 'Salah'])->assertStatus(422);
        $this->assertFalse($expense->fresh()->isVoided());

        $this->send('PATCH', route('goods-receipts.void', $receipt), ['reason' => 'Salah'])->assertOk();
        $this->send('PATCH', route('expenses.void', $expense), ['reason' => 'Salah'])->assertOk();
    }

    public function test_ac_expense_006_voided_expense_stays_stored_but_leaves_totals(): void
    {
        $expense = $this->makeExpense(5);
        $this->send('PATCH', route('expenses.void', $expense), [])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->send('PATCH', route('expenses.void', $expense), ['reason' => 'Nota ganda'])->assertOk();

        $this->assertModelExists($expense);
        $this->assertMetrics(['actual_out' => 0, 'direct_cost' => 0]);
        $this->assertEquals(0, $this->cash()['expense']);
    }

    public function test_ac_receipt_001_partial_then_complete_receipt(): void
    {
        $item = $this->makeExpense()->items->first();

        foreach ([[60, 45], [45, 0]] as [$qty, $remaining]) {
            $this->receive($item, $qty)->assertCreated();
            $this->getJson(route('shipments.data'))->assertJsonPath('data.items.0.remaining', $remaining);
        }

        $this->assertLot($item->fresh()->lot, 105, 0);
        $this->assertEquals([60.0, 45.0], StockMovement::query()->where('type', 'receipt')->orderBy('id')->pluck('qty')->all());
    }

    public function test_ac_receipt_002_receipt_above_remaining_is_rejected(): void
    {
        $item = $this->makeExpense()->items->first();
        $this->receive($item, 60)->assertCreated();

        $this->receive($item, 46)->assertStatus(422)->assertJsonValidationErrors('qty');
        $this->assertLot($item->fresh()->lot, 60, 0);
    }

    public function test_ac_receipt_003_linked_goods_are_allocated_up_to_the_need(): void
    {
        $item = $this->makeExpense(105, 60000, $this->makeOrder()->items->first())->items->first();

        $this->receive($item, 105)->assertCreated()
            ->assertJsonPath('data.allocated', 100)->assertJsonPath('data.available', 5);
        $this->assertLot($item->fresh()->lot, 105, 100);
    }

    public function test_ac_receipt_004_unused_receipt_is_voided_with_reversal(): void
    {
        $item = $this->makeExpense(10)->items->first();
        $receipt = $this->receive($item, 10)->assertCreated()->json('data.id');

        $this->send('PATCH', route('goods-receipts.void', $receipt), ['reason' => 'Salah hitung'])->assertOk();

        $this->assertLot($item->fresh()->lot, 0, 0);
        $reversal = StockMovement::query()->where('type', 'reversal')->sole();
        $this->assertEquals(-10.0, $reversal->qty);
        $this->assertNotNull($reversal->reversal_of_id);
        $this->send('PATCH', route('goods-receipts.void', $receipt), ['reason' => 'Ulang'])->assertStatus(422);
        $this->assertEquals(10.0, $item->fresh()->remainingQty());
    }

    public function test_ac_stock_001_general_stock_is_allocated_to_new_project(): void
    {
        $lot = $this->makeGeneralLot(5);
        $order = $this->makeOrder(['qty' => 3], $this->makeProject('Proyek Baru'));

        $this->allocate($order->items->first(), $lot, 3)->assertCreated()->assertJsonPath('data.available', 2);
        $this->assertLot($lot, 5, 3);
    }

    public function test_ac_stock_002_allocation_above_available_is_rejected(): void
    {
        $lot = $this->makeLot(5);

        $this->allocate($this->makeOrder()->items->first(), $lot, 6)->assertStatus(422)->assertJsonValidationErrors('qty');
        $this->assertLot($lot, 5, 0);
        $this->assertDatabaseCount('stock_allocations', 0);
    }

    public function test_ac_stock_004_leftover_moves_to_general_stock_with_price_and_origin(): void
    {
        $lot = $this->makeLot(5);
        $general = StockLot::query()->findOrFail(
            $this->send('POST', route('inventory.transfer'), ['stock_lot_id' => $lot->id, 'qty' => 5])
                ->assertCreated()->json('data.lot_id')
        );

        $this->assertLot($lot, 0, 0);
        $this->assertLot($general, 5, 0);
        $this->assertNull($general->project_id);
        $this->assertSame($this->project->id, $general->origin_project_id);
        $this->assertEquals(60000, $general->unit_cost);
    }

    public function test_ac_stock_005_lot_of_another_project_must_be_moved_first(): void
    {
        $lot = $this->makeLot(5);
        $other = $this->makeProject('Proyek B');
        $order = $this->makeOrder(['qty' => 5], $other);
        $this->allocate($order->items->first(), $lot, 5)->assertStatus(422);
        $this->assertLot($lot, 5, 0);

        $general = $this->send('POST', route('inventory.transfer'), ['stock_lot_id' => $lot->id, 'qty' => 5])->json('data.lot_id');
        $this->allocate($order->items->first(), StockLot::query()->findOrFail($general), 5)->assertCreated();
        $this->readyToShip($order);
        $this->completeOrder($order)->assertOk();

        $this->assertMetrics(['hpp' => 300000], $other);
        $this->assertMetrics(['hpp' => 0]);
    }

    public function test_ac_stock_006_minus_adjustment_needs_reason_and_creates_loss(): void
    {
        $lot = $this->makeLot(5);
        $this->actingAs($this->userWithRole(RoleName::Admin, grant: [Permission::StockAdjust]));

        $this->send('POST', route('inventory.adjust'), ['stock_lot_id' => $lot->id, 'delta' => -1])
            ->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->assertLot($lot, 5, 0);

        $this->send('POST', route('inventory.adjust'), ['stock_lot_id' => $lot->id, 'delta' => -1, 'reason' => 'Hilang'])->assertOk();
        $this->assertLot($lot, 4, 0);
        $this->assertEquals(-1.0, StockMovement::query()->where('type', 'adjustment')->sole()->qty);
        $loss = LossRecord::query()->sole();
        $this->assertSame('penyesuaian', $loss->type->value);
        $this->assertEquals(60000, $loss->amount);

        $this->send('PATCH', route('losses.void', $loss), ['reason' => 'Ketemu'])->assertStatus(422);
        $this->send('POST', route('inventory.adjust'), ['stock_lot_id' => $lot->id, 'delta' => 2, 'reason' => 'Ketemu'])->assertOk();
        $this->assertLot($lot, 6, 0);
    }

    public function test_ac_stock_007_manual_stock_creates_one_general_lot_and_movement(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Admin, grant: [Permission::StockAdjust]));
        $this->send('POST', route('inventory.manual'), [
            'name' => 'Kancing', 'unit' => 'pcs', 'qty' => 10, 'unit_cost' => '500', 'reason' => 'Stok awal',
        ])->assertCreated();

        $lot = StockLot::query()->sole();
        $this->assertNull($lot->project_id);
        $this->assertLot($lot, 10, 0);
        $movement = StockMovement::query()->sole();
        $this->assertEquals(['manual_in', 10.0], [$movement->type->value, $movement->qty]);
    }
}
