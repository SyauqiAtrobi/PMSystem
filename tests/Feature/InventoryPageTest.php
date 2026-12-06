<?php

namespace Tests\Feature;

use App\Enums\MovementType;
use App\Enums\Permission;
use App\Enums\RoleName;
use App\Models\StockAllocation;
use App\Models\StockLot;
use App\Models\StockMovement;
use App\Models\User;
use Tests\ScenarioTestCase;

class InventoryPageTest extends ScenarioTestCase
{
    private function stockStaff(): User
    {
        return $this->userWithRole(RoleName::Staff, grant: [Permission::StockView, Permission::StockManage, Permission::StockAdjust], revoke: [Permission::AmountsView]);
    }

    public function test_stock_pages_render_without_inline_handlers(): void
    {
        $order = $this->makeOrder();

        foreach ([route('inventory.index'), route('projects.show', $this->project)] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('id="transfer-form"', false)
                ->assertSee('id="adjust-form"', false)
                ->assertSee('id="manual-form"', false)
                ->assertDontSee('onclick=', false);
        }

        $this->get(route('orders.show', $order))->assertOk()
            ->assertSee('id="allocate-form"', false)
            ->assertSee('data-allocate="'.$order->items->first()->id.'"', false)
            ->assertSee('Kurang 100');
    }

    public function test_general_and_project_stock_are_listed_separately_with_origin(): void
    {
        $general = $this->makeGeneralLot(5);
        $project = $this->makeLot(7);

        $this->getJson(route('inventory.data', ['scope' => 'general']))->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $general->id)
            ->assertJsonPath('data.items.0.origin_project', $this->project->name)
            ->assertJsonPath('data.items.0.can_transfer', false);
        $this->getJson(route('inventory.data', ['scope' => 'project', 'available' => '1']))->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $project->id)
            ->assertJsonPath('data.items.0.can_transfer', true);
    }

    public function test_staff_without_amounts_is_limited_to_general_stock_and_own_projects(): void
    {
        $hidden = $this->makeLot(7, 1234567);
        $general = $this->makeGeneralLot(5, 1234567);
        $item = $this->makeOrder()->items->first();
        $this->allocate($item, $hidden, 2)->assertCreated();
        $allocation = StockAllocation::query()->sole();

        $staff = $this->stockStaff();
        $this->actingAs($staff);
        $this->getJson(route('inventory.data'))->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $general->id)
            ->assertJsonMissingPath('data.items.0.unit_cost')
            ->assertJsonMissingPath('data.items.0.value');
        $movements = $this->getJson(route('inventory.movements'))->assertOk();
        $this->assertSame([MovementType::TransferIn->value], array_column($movements->json('data.items'), 'type'));
        $this->assertStringNotContainsString('1234567', $movements->getContent());

        $this->send('POST', route('inventory.transfer'), ['stock_lot_id' => $hidden->id, 'qty' => 1])->assertForbidden();
        $this->send('POST', route('inventory.adjust'), ['stock_lot_id' => $hidden->id, 'delta' => 1, 'reason' => 'x'])->assertForbidden();
        $this->send('POST', route('inventory.manual'), [
            'project_id' => $this->project->id, 'name' => 'A', 'unit' => 'pcs', 'qty' => 1, 'unit_cost' => '1', 'reason' => 'x',
        ])->assertForbidden();
        $this->send('DELETE', route('stock-allocations.destroy', $allocation))->assertForbidden();
        $this->assertLot($hidden->fresh(), 7, 2);

        $this->addMember($staff);
        $this->actingAs($staff->fresh())->get(route('inventory.index'))->assertOk()->assertDontSee('Nilai');
        $this->getJson(route('inventory.data', ['scope' => 'project', 'available' => '1']))->assertJsonCount(1, 'data.items');
        $this->send('DELETE', route('stock-allocations.destroy', $allocation))->assertOk();
    }

    public function test_view_only_user_gets_no_stock_actions(): void
    {
        $this->makeGeneralLot();
        $staff = $this->addMember($this->userWithRole(RoleName::Staff, grant: [Permission::StockView], revoke: [Permission::StockManage, Permission::StockAdjust]));

        $this->actingAs($staff)->get(route('inventory.index'))->assertOk()
            ->assertDontSee('transfer-form', false)->assertDontSee('adjust-form', false)->assertDontSee('data-stock-manual', false);
        $this->getJson(route('inventory.data'))->assertJsonPath('data.items.0.can_adjust', false);
        $this->get(route('orders.show', $this->makeOrderAsAdmin()))->assertOk()->assertDontSee('data-allocate=', false);
    }

    public function test_every_movement_links_to_its_source(): void
    {
        $lot = $this->makeLot(10);
        $expense = $lot->expenseItem->expense;
        $this->send('POST', route('inventory.transfer'), ['stock_lot_id' => $lot->id, 'qty' => 4])->assertCreated();
        $this->send('POST', route('inventory.adjust'), ['stock_lot_id' => $lot->id, 'delta' => -1, 'reason' => 'Hilang'])->assertOk();
        $general = StockLot::query()->whereNull('project_id')->sole();

        $urls = collect($this->getJson(route('inventory.movements'))->assertOk()->json('data.items'))->pluck('reference.url', 'type');
        $this->assertSame(route('expenses.show', $expense), $urls['receipt']);
        $this->assertStringContainsString('stock_lot_id='.$general->id, $urls['transfer_out']);
        $this->assertStringContainsString('stock_lot_id='.$lot->id, $urls['transfer_in']);
        $this->assertStringContainsString('/damage-reports/', $urls['adjustment']);

        $this->get($urls['transfer_out'])->assertOk()->assertSee('Riwayat lot #'.$general->id);
        $this->getJson(route('inventory.movements', ['search' => 'Hilang']))->assertJsonCount(1, 'data.items');
        $this->getJson(route('inventory.movements', ['type' => 'receipt']))->assertJsonCount(1, 'data.items');
        $this->getJson(route('inventory.movements', ['to' => '2000-01-01']))->assertJsonCount(0, 'data.items');
    }

    public function test_reversed_receipt_links_to_the_original_expense(): void
    {
        $item = $this->makeExpense(3)->items->first();
        $receipt = $this->receive($item, 3)->assertCreated()->json('data.id') ?? $item->receipts()->sole()->id;
        $this->send('PATCH', route('goods-receipts.void', $receipt), ['reason' => 'Salah'])->assertOk();

        $reversal = StockMovement::query()->whereNotNull('reversal_of_id')->sole();
        $row = collect($this->getJson(route('inventory.movements'))->json('data.items'))->firstWhere('id', $reversal->id);
        $this->assertSame(route('expenses.show', $item->expense_id), $row['reference']['url']);
    }

    public function test_adjustment_errors_belong_to_the_difference_field(): void
    {
        $lot = $this->makeLot(5);
        $adjust = fn (int $delta, string $reason = 'Opname') => $this->send('POST', route('inventory.adjust'), [
            'stock_lot_id' => $lot->id, 'delta' => $delta, 'reason' => $reason,
        ]);

        $adjust(0)->assertStatus(422)->assertJsonValidationErrors('delta');
        $adjust(-6)->assertStatus(422)->assertJsonValidationErrors('delta');
        $adjust(1, '')->assertStatus(422)->assertJsonValidationErrors('reason');
        $adjust(2)->assertOk();
        $this->assertLot($lot->fresh(), 7, 0);
    }

    public function test_order_offers_own_and_general_lots_and_shows_allocations(): void
    {
        $order = $this->makeOrder();
        $item = $order->items->first();
        $general = $this->makeGeneralLot(5);
        $own = $this->makeLot(8);
        $this->makeLot(9, project: $this->makeProject('Proyek Lain'));

        $lots = $this->getJson(route('orders.stock', $order))->assertOk()->json('data.lots');
        $this->assertSame([$general->id, $own->id], array_column($lots, 'id'));

        $this->allocate($item, $own, 8)->assertCreated();
        $this->allocate($item, $own, 1)->assertStatus(422)->assertJsonValidationErrors('qty');
        $allocation = StockAllocation::query()->sole();
        $this->get(route('orders.show', $order))->assertSee('8/100')->assertSee('Kurang 92')
            ->assertSee('data-allocation-release="'.$allocation->id.'"', false);

        $this->send('DELETE', route('stock-allocations.destroy', $allocation))->assertOk();
        $this->assertLot($own->fresh(), 8, 0);
        $this->get(route('orders.show', $order))->assertSee('0/100');
    }

    private function makeOrderAsAdmin(): string
    {
        $staff = auth()->user();
        $order = $this->actingAs($this->owner)->makeOrder();
        $this->actingAs($staff);

        return (string) $order->id;
    }
}
