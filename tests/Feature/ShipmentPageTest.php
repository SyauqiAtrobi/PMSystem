<?php

namespace Tests\Feature;

use App\Enums\RoleName;
use Tests\ScenarioTestCase;

class ShipmentPageTest extends ScenarioTestCase
{
    public function test_shipment_page_and_project_tab_render_for_staff_without_amounts(): void
    {
        $this->makeExpense(5, 1234567);
        $this->actingAs($this->addMember($this->userWithRole(RoleName::Staff)));

        foreach ([route('shipments.index'), route('projects.show', $this->project)] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('id="receipt-form"', false)
                ->assertDontSee('onclick=', false);
        }

        $this->getJson(route('shipments.data'))->assertOk()
            ->assertJsonMissingPath('data.items.0.unit_price')
            ->assertJsonPath('data.items.0.expense_url', null);
    }

    public function test_status_follows_received_and_undelivered_quantities(): void
    {
        $item = $this->makeExpense(10)->items->first();
        $status = fn (): string => $this->getJson(route('shipments.data'))->assertOk()->json('data.items.0.status_label');

        $this->assertSame('Belum datang', $status());
        $this->receive($item, 4)->assertCreated();
        $this->assertSame('Sebagian', $status());
        $this->supplierReturn($item, 2, ['is_undelivered' => true])->assertCreated();
        $this->getJson(route('shipments.data'))
            ->assertJsonPath('data.items.0.undelivered', 2)->assertJsonPath('data.items.0.remaining', 4);
        $this->receive($item, 4)->assertCreated();
        $this->assertSame('Lengkap', $status());
    }

    public function test_pending_filter_only_lists_goods_still_awaited(): void
    {
        $complete = $this->makeExpense(3)->items->first();
        $this->receive($complete, 3)->assertCreated();
        $settled = $this->makeExpense(3)->items->first();
        $this->receive($settled, 1)->assertCreated();
        $this->supplierReturn($settled, 2, ['is_undelivered' => true])->assertCreated();
        $voided = $this->makeExpense(3);
        $this->send('PATCH', route('expenses.void', $voided), ['reason' => 'Ganda'])->assertOk();
        $partial = $this->makeExpense(3)->items->first();
        $this->receive($partial, 1)->assertCreated();

        $this->getJson(route('shipments.data', ['pending' => '1']))->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $partial->id);
        $this->getJson(route('shipments.data'))->assertJsonCount(4, 'data.items');
    }

    public function test_receipt_message_states_allocated_and_available_stock(): void
    {
        $item = $this->makeExpense(105, 60000, $this->makeOrder()->items->first())->items->first();

        $this->assertStringContainsString(
            '100 teralokasi, 5 tersedia',
            $this->receive($item, 105)->assertCreated()->json('message'),
        );
    }

    public function test_purchase_quantity_cannot_drop_below_received_and_undelivered(): void
    {
        $expense = $this->makeExpense(10, 1000);
        $item = $expense->items->first();
        $this->receive($item, 4)->assertCreated();
        $this->supplierReturn($item, 2, ['is_undelivered' => true])->assertCreated();
        $update = fn (int $qty) => $this->send('PUT', route('expenses.update', $expense), [
            'expense_date' => $this->today(), 'amount' => '10000', 'description' => 'Nota',
            'items' => [['id' => $item->id, 'name' => 'Kaos', 'qty' => $qty, 'unit_price' => '1000']],
        ]);

        $update(5)->assertStatus(422)->assertJsonValidationErrors('items');
        $update(6)->assertOk();
    }
}
