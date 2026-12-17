<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\RefundStatus;
use App\Enums\RoleName;
use App\Models\Attachment;
use App\Models\Order;
use App\Models\Refund;
use App\Models\StockAllocation;
use App\Models\StockReturn;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\ScenarioTestCase;

class ReturnPageTest extends ScenarioTestCase
{
    private function completedOrder(): Order
    {
        $order = $this->makeOrder();
        $this->allocate($order->items->first(), $this->makeLot(100), 100)->assertCreated();
        $this->readyToShip($order);
        $this->completeOrder($order)->assertOk();

        return $order;
    }

    public function test_return_and_refund_tabs_follow_permission(): void
    {
        $this->get(route('returns.index'))->assertOk()
            ->assertSee('data-return-create', false)->assertSee('data-refund-create', false)
            ->assertSee('value="pelanggan"', false)->assertDontSee('onclick=', false);

        $this->actingAs($this->userWithRole(RoleName::Staff))->get(route('returns.index'))->assertForbidden();
        $staff = $this->addMember($this->userWithRole(RoleName::Staff, grant: [Permission::RefundsManage]));
        $this->actingAs($staff)->get(route('returns.index'))->assertOk()
            ->assertSee('refunds-table', false)
            ->assertDontSee('returns-table', false)->assertDontSee('return-form', false)
            ->assertDontSee('data-refund-create', false);
    }

    public function test_returns_and_refunds_of_hidden_projects_are_not_reachable(): void
    {
        $item = $this->makeExpense(5)->items->first();
        $this->receive($item, 5)->assertCreated();
        $this->supplierReturn($item, 2)->assertCreated();
        $return = StockReturn::query()->sole();
        $refund = $return->refunds()->sole();

        $staff = $this->userWithRole(RoleName::Staff, grant: [Permission::ReturnsManage, Permission::RefundsManage]);
        $this->actingAs($staff);
        $this->getJson(route('returns.data'))->assertOk()->assertJsonCount(0, 'data.items');
        $this->getJson(route('refunds.data'))->assertOk()->assertJsonCount(0, 'data.items');
        $this->getJson(route('returns.options', $this->project))->assertForbidden();
        $this->get(route('returns.show', $return))->assertForbidden();
        $this->send('PATCH', route('returns.close', $return))->assertForbidden();
        $this->send('PATCH', route('returns.cancel', $return), ['reason' => 'x'])->assertForbidden();
        $this->send('PATCH', route('refunds.realize', $refund), ['realized_date' => $this->today()])->assertForbidden();
        $this->send('PATCH', route('refunds.cancel', $refund))->assertForbidden();
        $this->send('POST', route('refunds.store'), ['project_id' => $this->project->id, 'kind' => 'kompensasi', 'amount' => 1000])->assertForbidden();

        $this->addMember($staff);
        $this->actingAs($staff->fresh())->get(route('returns.show', $return))->assertOk();
        $this->getJson(route('returns.data'))->assertJsonCount(1, 'data.items');
    }

    public function test_returnable_items_show_limits_and_hide_prices(): void
    {
        $item = $this->makeExpense(10)->items->first();
        $this->receive($item, 6)->assertCreated();
        $order = $this->completedOrder();
        $this->customerReturn($order, 30, 'rusak')->assertCreated();

        $this->getJson(route('returns.options', [$this->project, 'type' => 'supplier']))->assertOk()
            ->assertJsonPath('data.items.0.id', $item->id)
            ->assertJsonPath('data.items.0.available', 6)
            ->assertJsonPath('data.items.0.undelivered', 4)
            ->assertJsonStructure(['data' => ['items' => [['unit_price']]]]);
        $this->getJson(route('returns.options', [$this->project, 'type' => 'pelanggan']))->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.available', 70);

        $staff = $this->addMember($this->userWithRole(RoleName::Staff, grant: [Permission::ReturnsManage]));
        $this->actingAs($staff)->getJson(route('returns.options', $this->project))->assertOk()
            ->assertJsonMissingPath('data.items.0.unit_price');
    }

    public function test_return_page_hides_amounts_without_permission(): void
    {
        $item = $this->makeExpense(5, 12345)->items->first();
        $this->receive($item, 5)->assertCreated();
        $this->supplierReturn($item, 2)->assertCreated();
        $return = StockReturn::query()->sole();

        $this->get(route('returns.show', $return))->assertOk()->assertSee('Rp24.690');
        $staff = $this->addMember($this->userWithRole(RoleName::Staff, grant: [Permission::ReturnsManage, Permission::RefundsManage]));
        $this->actingAs($staff)->get(route('returns.show', $return))->assertOk()
            ->assertSee('data-refund-realize', false)
            ->assertDontSee('24.690')->assertDontSee('24690')->assertDontSee('12.345')->assertDontSee('12345');
    }

    public function test_close_confirmation_states_the_shortfall_and_response_matches_the_loss(): void
    {
        $item = $this->makeExpense(5, 10000)->items->first();
        $this->receive($item, 5)->assertCreated();
        $this->supplierReturn($item, 4, ['resolution' => 'penggantian'])->assertCreated();
        $return = StockReturn::query()->sole();
        $this->receive($item, 1, ['return_id' => $return->id])->assertCreated();

        $this->get(route('returns.show', $return))->assertOk()
            ->assertSee('Nilai Rp30.000 yang belum dikembalikan')
            ->assertSee('1/4')
            ->assertDontSee('data-accept="Batalkan retur"', false);
        $this->send('PATCH', route('returns.close', $return))->assertOk()->assertJsonPath('data.shortfall', 30000);
        $this->assertDatabaseHas('loss_records', ['return_id' => $return->id, 'amount' => 30000]);
    }

    public function test_replaced_goods_cannot_be_refunded_again_and_closed_return_takes_no_refund(): void
    {
        $item = $this->makeExpense(5, 10000)->items->first();
        $this->receive($item, 5)->assertCreated();
        $this->supplierReturn($item, 4, ['resolution' => 'penggantian'])->assertCreated();
        $return = StockReturn::query()->sole();
        $this->receive($item, 1, ['return_id' => $return->id])->assertCreated();
        $refund = fn (int $amount) => $this->send('POST', route('refunds.store'), [
            'project_id' => $this->project->id, 'return_id' => $return->id, 'kind' => 'retur', 'amount' => $amount,
        ]);

        $refund(30001)->assertStatus(422)->assertJsonValidationErrors('amount');
        $refund(10000)->assertCreated();
        $this->send('PATCH', route('refunds.realize', Refund::query()->sole()), ['realized_date' => $this->today()])->assertOk();
        $this->send('PATCH', route('returns.close', $return))->assertOk()->assertJsonPath('data.shortfall', 20000);
        $refund(1000)->assertStatus(422)->assertJsonValidationErrors('return_id');
    }

    public function test_undelivered_goods_can_only_be_refunded(): void
    {
        $item = $this->makeExpense(5)->items->first();

        $this->supplierReturn($item, 2, ['is_undelivered' => 1, 'resolution' => 'penggantian'])
            ->assertStatus(422)->assertJsonValidationErrors('resolution');
        $this->supplierReturn($item, 2, ['is_undelivered' => 1])->assertCreated();
    }

    public function test_customer_replacement_is_issued_and_undone_from_the_return_page(): void
    {
        $order = $this->completedOrder();
        $lot = $this->makeLot(10);
        $this->customerReturn($order, 5, 'rusak', ['resolution' => 'penggantian'])->assertCreated();
        $return = StockReturn::query()->sole();
        $page = fn () => $this->get(route('returns.show', $return))->assertOk();

        $page()->assertSee('Barang pengganti baru dikeluarkan 0 dari 5')->assertSee('lot #'.$lot->id);
        $this->send('POST', route('stock-allocations.store'), ['return_id' => $return->id, 'stock_lot_id' => $lot->id, 'qty' => 5])->assertCreated();
        $allocation = StockAllocation::query()->where('return_id', $return->id)->sole();
        $page()->assertSee('5/5')->assertSee(route('stock-allocations.destroy', $allocation), false)->assertDontSee('return-barrier', false);

        $this->send('DELETE', route('stock-allocations.destroy', $allocation))->assertOk();
        $this->assertLot($lot->fresh(), 10, 0);
        $page()->assertSee('0/5')->assertSee('return-barrier', false);
    }

    public function test_realization_needs_a_date_and_stores_the_proof(): void
    {
        Storage::fake('local');
        $item = $this->makeExpense(5)->items->first();
        $this->receive($item, 5)->assertCreated();
        $this->supplierReturn($item, 2)->assertCreated();
        $refund = StockReturn::query()->sole()->refunds()->sole();

        $this->send('PATCH', route('refunds.realize', $refund), [])->assertStatus(422)->assertJsonValidationErrors('realized_date');
        $this->assertSame(RefundStatus::Diproses, $refund->fresh()->status);

        $this->send('PATCH', route('refunds.realize', $refund), [
            'realized_date' => $this->today(),
            'file' => UploadedFile::fake()->image('bukti.jpg'),
        ])->assertOk();
        $this->assertSame(RefundStatus::Terealisasi, $refund->fresh()->status);
        $proof = $refund->attachments()->sole();
        $this->getJson(route('refunds.data'))->assertJsonPath('data.items.0.files.0.name', 'bukti.jpg');

        $staff = $this->addMember($this->userWithRole(RoleName::Staff, grant: [Permission::RefundsManage]));
        $this->actingAs($staff)->getJson(route('refunds.data'))->assertJsonCount(0, 'data.items.0.files');
        $this->get(route('attachments.show', $proof))->assertForbidden();
    }

    public function test_return_documentation_can_be_uploaded_and_deleted(): void
    {
        Storage::fake('local');
        $item = $this->makeExpense(5)->items->first();
        $this->receive($item, 5)->assertCreated();
        $this->supplierReturn($item, 2)->assertCreated();
        $return = StockReturn::query()->sole();

        $this->send('POST', route('returns.attachments.store', $return), ['file' => UploadedFile::fake()->image('cacat.jpg')])->assertCreated();
        $attachment = Attachment::query()->sole();
        $this->get(route('returns.show', $return))->assertSee('cacat.jpg');

        $outsider = $this->userWithRole(RoleName::Staff, grant: [Permission::ReturnsManage]);
        $this->actingAs($outsider)->get(route('attachments.show', $attachment))->assertForbidden();
        $this->send('POST', route('returns.attachments.store', $return), ['file' => UploadedFile::fake()->image('x.jpg')])->assertForbidden();

        $this->actingAs($this->owner)->send('DELETE', route('attachments.destroy', $attachment))->assertOk();
    }

    public function test_pending_refund_can_be_viewed_and_edited_within_the_return_limit(): void
    {
        $item = $this->makeExpense(5)->items->first();
        $this->receive($item, 5)->assertCreated();
        $this->supplierReturn($item, 2)->assertCreated();
        $refund = StockReturn::query()->sole()->refunds()->sole();
        $limit = (float) $refund->amount;

        $this->get(route('refunds.show', $refund))->assertOk()
            ->assertSee($refund->code)->assertSee('data-refund-edit', false)->assertSee('refund-edit-form', false);

        $this->send('PATCH', route('refunds.update', $refund), ['amount' => $limit + 1000, 'notes' => 'x'])
            ->assertStatus(422)->assertJsonValidationErrors('amount');
        $this->send('PATCH', route('refunds.update', $refund), ['amount' => $limit - 500, 'notes' => 'Dipotong ongkir'])->assertOk();
        $this->assertSame($limit - 500, (float) $refund->fresh()->amount);
        $this->assertSame('Dipotong ongkir', $refund->fresh()->notes);

        $this->send('PATCH', route('refunds.realize', $refund), ['realized_date' => $this->today()])->assertOk();
        $this->send('PATCH', route('refunds.update', $refund), ['amount' => 1000])->assertStatus(422);
        $this->get(route('refunds.show', $refund))->assertOk()->assertDontSee('data-refund-edit', false);
    }

    public function test_open_return_date_and_reason_can_be_edited_but_not_stock_fields(): void
    {
        $item = $this->makeExpense(5)->items->first();
        $this->receive($item, 5)->assertCreated();
        $this->supplierReturn($item, 2)->assertCreated();
        $return = StockReturn::query()->sole();

        $this->get(route('returns.show', $return))->assertOk()->assertSee('data-return-edit', false);
        $this->getJson(route('returns.data'))->assertJsonPath('data.items.0.can_edit', true);

        $this->send('PATCH', route('returns.update', $return), ['return_date' => '', 'reason' => ''])->assertStatus(422);
        $this->send('PATCH', route('returns.update', $return), ['return_date' => '2026-11-02', 'reason' => 'Cacat jahit', 'qty' => 99])->assertOk();
        $fresh = $return->fresh();
        $this->assertSame('Cacat jahit', $fresh->reason);
        $this->assertSame('2026-11-02', $fresh->return_date->toDateString());
        $this->assertEquals(2.0, $fresh->qty);

        $this->send('PATCH', route('returns.cancel', $return), ['reason' => 'Salah catat'])->assertOk();
        $this->send('PATCH', route('returns.update', $return), ['return_date' => '2026-11-03', 'reason' => 'x'])->assertStatus(422);
        $this->getJson(route('returns.data'))->assertJsonPath('data.items.0.can_edit', false);
    }

    public function test_refunds_cannot_be_sorted_by_hidden_amount(): void
    {
        foreach ([3000, 1000, 2000] as $amount) {
            $this->send('POST', route('refunds.store'), ['project_id' => $this->project->id, 'kind' => 'pembatalan', 'amount' => $amount])->assertCreated();
        }
        $amounts = fn () => collect($this->getJson(route('refunds.data', ['sort' => 'amount']))->assertOk()->json('data.items'))
            ->map(fn (array $row) => (int) Refund::query()->find($row['id'])->amount)->all();

        $this->assertSame([1000, 2000, 3000], $amounts());
        $this->actingAs($this->addMember($this->userWithRole(RoleName::Staff, grant: [Permission::RefundsManage])));
        $this->assertSame([2000, 1000, 3000], $amounts());
    }

    public function test_refund_order_must_belong_to_the_project(): void
    {
        $order = $this->makeOrder();
        $other = $this->makeProject('Lain');

        $this->send('POST', route('refunds.store'), ['project_id' => $other->id, 'order_id' => $order->id, 'kind' => 'pembatalan', 'amount' => 1000])
            ->assertStatus(422)->assertJsonValidationErrors('order_id');
    }

    public function test_project_and_order_pages_link_to_returns(): void
    {
        $order = $this->completedOrder();

        $this->get(route('orders.show', $order))->assertOk()->assertSee('create=pelanggan', false);
        $this->get(route('projects.show', $this->project))->assertOk()
            ->assertSee('project-returns', false)->assertSee('project-refunds', false);

        $this->actingAs($this->addMember($this->userWithRole(RoleName::Staff)));
        $this->get(route('orders.show', $order))->assertOk()->assertDontSee('create=pelanggan', false);
        $this->get(route('projects.show', $this->project))->assertOk()->assertDontSee('project-returns', false);
    }
}
