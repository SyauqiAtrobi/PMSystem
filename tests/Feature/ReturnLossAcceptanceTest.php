<?php

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Models\ExpenseItem;
use App\Models\LossRecord;
use App\Models\Order;
use App\Models\Refund;
use App\Models\StockLot;
use App\Models\StockReturn;
use Tests\ScenarioTestCase;

class ReturnLossAcceptanceTest extends ScenarioTestCase
{
    private function realize(Refund $refund): void
    {
        $this->send('PATCH', route('refunds.realize', $refund), ['realized_date' => $this->today()])->assertOk();
    }

    private function purchasedItem(int $qty): ExpenseItem
    {
        return $this->makeLot($qty)->expenseItem;
    }

    public function test_ac_return_001_supplier_return_reduces_stock_but_not_cash(): void
    {
        $item = $this->purchasedItem(5);
        $before = $this->cash();

        $this->supplierReturn($item, 3)->assertCreated();

        $this->assertLot($item->lot, 2, 0);
        $this->assertSame($before, $this->cash());
    }

    public function test_ac_return_002_partial_refund_creates_one_loss_when_closed(): void
    {
        $item = $this->purchasedItem(5);
        $return = $this->findReturn($this->supplierReturn($item, 3, ['credit_amount' => '150000']));
        $this->realize($return->refunds->first());
        $this->assertBooksBalance();

        $this->send('PATCH', route('returns.close', $return))->assertOk();
        $this->send('PATCH', route('returns.close', $return))->assertStatus(422);

        $this->assertEquals(150000, $this->cash()['refund_in']);
        $loss = LossRecord::query()->sole();
        $this->assertSame('selisih_retur', $loss->type->value);
        $this->assertEquals(30000, $loss->amount);
    }

    public function test_ac_return_003_replacement_enters_same_lot_without_new_expense(): void
    {
        $item = $this->makeExpense(10)->items->first();
        $this->receive($item, 7)->assertCreated();
        $return = $this->findReturn($this->supplierReturn($item, 3, ['resolution' => 'penggantian']));
        $lot = $item->fresh()->lot;
        $this->assertLot($lot, 4, 0);

        $this->receive($item, 4, ['return_id' => $return->id])->assertStatus(422);
        $this->receive($item, 1, ['return_id' => $return->id])->assertCreated();
        $this->assertBooksBalance();
        $this->receive($item, 3, ['return_id' => $return->id])->assertStatus(422);
        $this->receive($item, 2, ['return_id' => $return->id])->assertCreated();
        $this->send('PATCH', route('returns.close', $return))->assertOk();

        $this->assertLot($lot, 7, 0);
        $this->assertSame(1, StockLot::query()->count());
        $this->assertEquals(60000, $lot->unit_cost);
        $this->assertEquals(3.0, $item->fresh()->remainingQty());
        $this->assertEquals(600000, $this->cash()['expense']);
        $this->assertDatabaseCount('loss_records', 0);
    }

    public function test_ac_return_004_good_customer_return_matches_simulation(): void
    {
        $order = $this->simulation();
        $this->customerReturn($order, 10, 'layak_stok')->assertCreated();

        $this->assertMetrics([
            'revenue' => 9000000, 'hpp' => 5400000, 'gross_profit' => 2700000, 'margin' => 30, 'inventory_value' => 900000,
        ]);
        $this->assertLot(StockLot::query()->sole(), 15, 0);
        $this->assertSame('retur', $order->fresh()->status->value);
    }

    public function test_ac_return_005_damaged_customer_return_adds_loss_not_stock(): void
    {
        $order = $this->simulation();
        $return = $this->findReturn($this->customerReturn($order, 10, 'rusak'));

        $this->assertLot(StockLot::query()->sole(), 5, 0);
        $this->assertMetrics(['revenue' => 9000000, 'hpp' => 5400000, 'losses' => 600000, 'project_result' => 2100000]);
        $this->assertBooksBalance();

        $this->send('PATCH', route('returns.cancel', $return), ['reason' => 'Salah catat'])->assertOk();
        $this->assertLot(StockLot::query()->sole(), 5, 0);
        $this->assertMetrics(['revenue' => 10000000, 'hpp' => 6000000, 'losses' => 0]);
        $this->assertSame('selesai', $order->fresh()->status->value);
    }

    public function test_ac_return_006_return_above_sold_qty_is_rejected(): void
    {
        $order = $this->simulation();
        $this->customerReturn($order, 95, 'layak_stok')->assertCreated();

        $this->customerReturn($order, 6, 'layak_stok')->assertStatus(422)->assertJsonValidationErrors('qty');
        $this->customerReturn($order, 5, 'layak_stok')->assertCreated();
        $this->assertMetrics(['revenue' => 0, 'hpp' => 0]);
    }

    public function test_ac_return_006_return_from_several_lots_uses_each_lot_cost(): void
    {
        $order = $this->makeOrder(['qty' => 10]);
        $cheap = $this->makeLot(6, 1000);
        $dear = $this->makeLot(4, 5000);
        $this->allocate($order->items->first(), $cheap, 6)->assertCreated();
        $this->allocate($order->items->first(), $dear, 4)->assertCreated();
        $this->readyToShip($order);
        $this->completeOrder($order)->assertOk();

        $this->customerReturn($order, 7, 'layak_stok')->assertStatus(422)->assertJsonValidationErrors('qty');
        $this->customerReturn($order, 4, 'layak_stok')->assertCreated();
        $this->customerReturn($order, 6, 'layak_stok')->assertCreated();

        $this->assertLot($cheap, 6, 0);
        $this->assertLot($dear, 4, 0);
        $this->assertMetrics(['hpp' => 0]);
    }

    public function test_ac_return_007_undelivered_goods_clear_remaining_without_stock(): void
    {
        $item = $this->makeExpense(10)->items->first();
        $this->receive($item, 5)->assertCreated();

        $return = $this->findReturn($this->supplierReturn($item, 5, ['is_undelivered' => true]));
        $this->assertEquals(0.0, $item->fresh()->remainingQty());
        $this->assertLot($item->fresh()->lot, 5, 0);
        $this->assertBooksBalance();

        $this->send('PATCH', route('refunds.cancel', $return->refunds->first()))->assertOk();
        $this->send('PATCH', route('returns.close', $return))->assertOk();
        $this->assertEquals(300000, LossRecord::query()->sole()->amount);
    }

    public function test_ac_refund_001_refund_counts_as_cash_only_when_realized(): void
    {
        $return = $this->findReturn($this->supplierReturn($this->purchasedItem(5), 3));
        $this->assertEquals(0, $this->cash()['refund_in']);

        $refund = $return->refunds->first();
        $this->send('PATCH', route('refunds.realize', $refund), [])->assertStatus(422)->assertJsonValidationErrors('realized_date');
        $this->realize($refund);
        $this->assertEquals(180000, $this->cash()['refund_in']);

        $this->send('PATCH', route('returns.cancel', $return), ['reason' => 'Terlambat'])->assertStatus(422);
    }

    public function test_ac_refund_002_realized_customer_refund_changes_only_cash(): void
    {
        $return = $this->findReturn($this->customerReturn($this->simulation(), 10, 'layak_stok'));
        $cashKeys = ['actual_in' => 0, 'actual_out' => 0, 'cash_difference' => 0];
        $before = $this->metrics();

        $this->realize($return->refunds->first());

        $after = $this->metrics();
        $this->assertSame(array_diff_key($before, $cashKeys), array_diff_key($after, $cashKeys));
        $this->assertEquals($before['actual_out'] + 1000000, $after['actual_out']);
    }

    private function reportDamage(StockLot $lot): LossRecord
    {
        $this->actingAs($this->addMember($this->userWithRole(RoleName::Staff)));
        $id = $this->send('POST', route('damage-reports.store'), [
            'stock_lot_id' => $lot->id, 'qty' => 2, 'incident_date' => $this->today(), 'description' => 'Sobek',
        ])->assertCreated()->json('data.id');
        $this->actingAs($this->owner);

        return LossRecord::query()->findOrFail($id);
    }

    public function test_ac_damage_001_staff_report_takes_effect_only_after_verification(): void
    {
        $lot = $this->makeLot(5);
        $loss = $this->reportDamage($lot);
        $this->assertLot($lot, 5, 0);
        $this->assertMetrics(['losses' => 0]);

        $this->send('PATCH', route('losses.verify', $loss))->assertOk();
        $this->assertLot($lot, 3, 0);
        $this->assertEquals(120000, $loss->fresh()->amount);
    }

    public function test_ac_damage_002_verified_damage_appears_once_in_project_report(): void
    {
        $loss = $this->reportDamage($this->makeLot(5));
        $this->send('PATCH', route('losses.verify', $loss))->assertOk();
        $this->send('PATCH', route('losses.verify', $loss))->assertStatus(422);

        $metrics = $this->metrics();
        $this->assertEquals(120000, $metrics['losses']);
        $this->assertCount(1, $metrics['details']['losses']);
    }

    public function test_ac_damage_003_rejected_or_voided_report_is_not_counted(): void
    {
        $lot = $this->makeLot(5);
        $rejected = $this->reportDamage($lot);
        $this->send('PATCH', route('losses.reject', $rejected), ['reason' => 'Bukan rusak'])->assertOk();

        $voided = $this->reportDamage($lot);
        $this->send('PATCH', route('losses.verify', $voided))->assertOk();
        $this->assertLot($lot, 3, 0);
        $this->send('PATCH', route('losses.void', $voided), ['reason' => 'Salah lot'])->assertOk();
        $this->send('PATCH', route('losses.verify', $voided))->assertStatus(422);

        $this->assertLot($lot, 5, 0);
        $this->assertMetrics(['losses' => 0]);
    }

    /**
     * Semua komponen BR-30 bernilai sekaligus, termasuk refund sebagian, stok pindahan, dan stok manual.
     */
    public function test_br_030_identity_holds_per_purchase_line_for_every_component(): void
    {
        $order = $this->makeOrder(['qty' => 40]);
        $item = $this->makeExpense(100, 60000, $order->items->first())->items->first();
        $this->receive($item, 90)->assertCreated();
        $lot = $item->fresh()->lot;
        $this->readyToShip($order);
        $this->completeOrder($order)->assertOk();
        $this->customerReturn($order, 5, 'layak_stok')->assertCreated();
        $this->customerReturn($order, 2, 'rusak')->assertCreated();
        $partial = $this->findReturn($this->supplierReturn($item, 6));
        $this->send('PATCH', route('refunds.cancel', $partial->refunds->first()))->assertOk();
        $refund = $this->send('POST', route('refunds.store'), [
            'project_id' => $this->project->id, 'return_id' => $partial->id, 'kind' => 'retur', 'amount' => '100000',
        ])->assertCreated()->json('data.id');
        $this->realize(Refund::query()->findOrFail($refund));
        $this->supplierReturn($item, 3, ['is_undelivered' => true])->assertCreated();
        $this->send('PATCH', route('losses.verify', $this->reportDamage($lot)))->assertOk();
        $this->send('POST', route('inventory.adjust'), ['stock_lot_id' => $lot->id, 'delta' => 1, 'reason' => 'Lebih'])->assertOk();
        $this->send('POST', route('inventory.transfer'), ['stock_lot_id' => $lot->id, 'qty' => 8])->assertCreated();
        $this->send('POST', route('inventory.manual'), [
            'name' => 'Kancing', 'unit' => 'pcs', 'qty' => 10, 'unit_cost' => '500', 'reason' => 'Awal',
        ])->assertCreated();
        $this->send('POST', route('refunds.store'), [
            'project_id' => $this->project->id, 'kind' => 'kompensasi', 'amount' => '25000',
        ])->assertCreated();
        $second = $this->makeExpense(3, 7000)->items->first();

        $identity = $this->getJson(route('project-reports.show', $this->project))->json('data.reconciliation');
        $this->assertEquals([
            'purchase_value' => 6021000, 'undelivered' => 7 * 60000 + 21000, 'inventory' => 48 * 60000,
            'hpp' => 33 * 60000, 'losses' => 4 * 60000, 'supplier_returns_open' => 9 * 60000 - 100000,
            'supplier_refunds' => 100000, 'adjustment_in' => 60000, 'difference' => 0, 'balanced' => true,
        ], array_diff_key($identity, ['lines' => 0]));
        $this->assertSame([$item->id, $second->id], array_column($identity['lines'], 'expense_item_id'));
        $this->assertEquals([0, 0], array_column($identity['lines'], 'difference'));
        $this->assertSame(1, Order::query()->count());
        $this->assertSame(4, StockReturn::query()->count());
    }

    public function test_br_021_customer_replacement_leaves_lot_and_adds_hpp(): void
    {
        $order = $this->simulation();
        $lot = StockLot::query()->sole();
        $return = $this->findReturn($this->customerReturn($order, 4, 'rusak', ['resolution' => 'penggantian']));
        $this->assertMetrics(['revenue' => 10000000, 'hpp' => 5760000, 'losses' => 240000]);

        $replace = fn (int $qty) => $this->send('POST', route('stock-allocations.store'), [
            'return_id' => $return->id, 'stock_lot_id' => $lot->id, 'qty' => $qty,
        ]);

        $this->send('PATCH', route('returns.close', $return))->assertStatus(422);
        $replace(5)->assertStatus(422)->assertJsonValidationErrors('qty');
        $allocation = $replace(3)->assertCreated()->assertJsonPath('data.available', 2)->json('data.id');
        $replace(2)->assertStatus(422);
        $this->assertBooksBalance();
        $this->send('PATCH', route('returns.cancel', $return), ['reason' => 'Salah'])->assertStatus(422);

        $this->send('DELETE', route('stock-allocations.destroy', $allocation))->assertOk();
        $this->assertLot($lot, 5, 0);
        $this->assertBooksBalance();

        $allocation = $replace(4)->assertCreated()->json('data.id');
        $this->assertLot($lot, 1, 0);
        $this->assertMetrics(['revenue' => 10000000, 'hpp' => 6000000, 'losses' => 240000, 'project_result' => 3460000]);
        $this->assertEquals(100.0, $order->items->first()->allocatedQty());

        $this->send('PATCH', route('returns.close', $return))->assertOk();
        $this->assertSame('selesai', $order->fresh()->status->value);
        $this->send('DELETE', route('stock-allocations.destroy', $allocation))->assertStatus(422);
        $this->customerReturn($order, 97, 'layak_stok')->assertStatus(422);
        $this->customerReturn($order, 96, 'layak_stok')->assertCreated();
    }

    public function test_br_021_replacement_of_untracked_item_closes_without_stock(): void
    {
        $order = $this->makeOrder(['qty' => 2, 'tracks_stock' => false]);
        $this->readyToShip($order);
        $this->completeOrder($order)->assertOk();
        $return = $this->findReturn($this->customerReturn($order, 1, 'tidak_kembali', ['resolution' => 'penggantian']));

        $this->send('PATCH', route('returns.close', $return))->assertOk();
        $this->assertMetrics(['revenue' => 200000, 'hpp' => 0]);
    }
}
