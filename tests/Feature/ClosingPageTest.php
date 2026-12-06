<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\RoleName;
use App\Models\Order;
use Tests\ScenarioTestCase;

class ClosingPageTest extends ScenarioTestCase
{
    private function orderWithStock(int $allocated = 100): Order
    {
        $order = $this->makeOrder();
        $this->allocate($order->items->first(), $this->makeLot(100), $allocated)->assertCreated();

        return $order;
    }

    public function test_order_page_lists_barriers_linked_to_the_item(): void
    {
        $order = $this->orderWithStock(40);
        $order->update(['status' => 'siap_kirim']);
        $item = $order->items->first();

        $this->get(route('orders.show', $order))->assertOk()
            ->assertSee('href="#item-'.$item->id.'"', false)
            ->assertSee('id="item-'.$item->id.'"', false)
            ->assertSee('baru teralokasi 40 dari 100')
            ->assertSee('belum dicentang')
            ->assertSee('aria-describedby="order-barriers"', false)
            ->assertSee('40 unit yang dialokasikan dilepas')
            ->assertDontSee('onclick=', false);
    }

    public function test_order_actions_follow_the_order_state(): void
    {
        $order = $this->orderWithStock();
        $page = fn () => $this->get(route('orders.show', $order))->assertOk();

        $page()->assertSee('data-order-action="cancel"', false)->assertDontSee('data-order-action="complete"', false);
        $this->readyToShip($order);
        $page()->assertSee('data-order-action="complete"', false)->assertSee('100 unit yang dialokasikan keluar dari stok')
            ->assertDontSee('order-barriers', false);
        $this->completeOrder($order)->assertOk();
        $page()->assertSee('data-order-action="reopen"', false)->assertSee('100 unit yang sudah keluar kembali ke stok')
            ->assertDontSee('data-order-action="cancel"', false);
        $this->customerReturn($order, 1, 'layak_stok')->assertCreated();
        $page()->assertDontSee('data-order-action="reopen"', false)->assertSee('karena memiliki retur pelanggan');
    }

    public function test_staff_sees_no_closing_actions(): void
    {
        $order = $this->orderWithStock();
        $this->actingAs($this->addMember($this->userWithRole(RoleName::Staff)));

        $this->get(route('orders.show', $order))->assertOk()->assertDontSee('data-order-action', false);
        $this->get(route('projects.show', $this->project))->assertOk()->assertDontSee('data-project-action', false);
    }

    public function test_project_page_links_each_barrier_and_marks_locked_project(): void
    {
        $order = $this->orderWithStock();
        $this->makeExpense(3);

        $this->get(route('projects.show', $this->project))->assertOk()
            ->assertSee('1 pesanan belum selesai')->assertSee('tab=pesanan', false)
            ->assertSee('1 baris pembelian')->assertSee('tab=kedatangan', false)
            ->assertSee('100 unit stok proyek')->assertSee('tab=stok', false)
            ->assertSee('aria-describedby="project-barriers"', false);

        $empty = $this->makeProject('Proyek Kosong');
        $this->send('POST', route('projects.cancel', $empty), ['reason' => 'Klien mundur'])->assertOk();
        $this->get(route('projects.show', $empty))->assertOk()
            ->assertSee('Alasan: Klien mundur')
            ->assertSee('data-project-action="reopen"', false)
            ->assertDontSee('data-project-action="complete"', false);
        $this->assertFalse($order->fresh()->isCompleted());
    }

    public function test_project_status_can_be_changed_between_open_statuses(): void
    {
        $project = $this->makeProject('Baru');
        $project->update(['status' => 'belum_dimulai']);
        $payload = ['name' => 'Baru', 'pic_id' => $this->owner->id, 'start_date' => $this->today()];
        $update = fn (array $extra) => $this->send('PUT', route('projects.update', $project), $payload + $extra);

        $update(['status' => 'berjalan'])->assertOk();
        $this->assertSame('berjalan', $project->fresh()->status->value);
        $update([])->assertOk();
        $this->assertSame('berjalan', $project->fresh()->status->value);
        $update(['status' => 'selesai'])->assertStatus(422)->assertJsonValidationErrors('status');
    }

    public function test_project_list_actions_follow_permission_and_lock(): void
    {
        $this->project->update(['status' => 'selesai']);
        $this->getJson(route('projects.data'))->assertOk()
            ->assertJsonPath('data.items.0.can_update', false)
            ->assertJsonPath('data.items.0.can_archive', true);

        $this->actingAs($this->addMember($this->userWithRole(RoleName::Staff)));
        $this->getJson(route('projects.data'))->assertJsonPath('data.items.0.can_archive', false);
        $this->get(route('projects.index'))->assertOk()
            ->assertDontSee('data-project-create', false)->assertDontSee('project-form', false);
    }

    public function test_all_available_project_stock_moves_to_general_at_once(): void
    {
        $order = $this->orderWithStock(40);
        $reserved = $order->items->first()->allocations()->sole()->lot;
        $free = $this->makeLot(7);
        $url = route('inventory.transfer-all', $this->project);

        $this->get(route('projects.show', $this->project))->assertSee('stock/transfer-all', false);
        $this->actingAs($this->userWithRole(RoleName::Staff, grant: [Permission::StockManage]))
            ->send('POST', $url)->assertForbidden();

        $this->actingAs($this->owner)->send('POST', $url)->assertCreated()->assertJsonPath('data.qty', 67);
        $this->assertLot($reserved->fresh(), 40, 40);
        $this->assertLot($free->fresh(), 0, 0);
        $this->send('POST', $url)->assertStatus(422)->assertJsonValidationErrors('stock');
    }

    public function test_project_manager_without_membership_cannot_close_project(): void
    {
        $staff = $this->userWithRole(RoleName::Staff, grant: [Permission::ProjectsManage, Permission::ProjectsReopen]);

        $this->actingAs($staff)->send('POST', route('projects.complete', $this->project))->assertForbidden();
        $this->send('POST', route('projects.cancel', $this->project), ['reason' => 'x'])->assertForbidden();
        $this->send('POST', route('projects.reopen', $this->project), ['reason' => 'x'])->assertForbidden();

        $this->addMember($staff);
        $this->actingAs($staff->fresh())->send('POST', route('projects.complete', $this->project))->assertOk();
    }
}
