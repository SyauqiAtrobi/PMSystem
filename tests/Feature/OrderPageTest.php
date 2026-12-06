<?php

namespace Tests\Feature;

use App\Enums\RoleName;
use Tests\ScenarioTestCase;

class OrderPageTest extends ScenarioTestCase
{
    public function test_order_pages_render_for_admin_without_inline_handlers(): void
    {
        $order = $this->makeOrder(['qty' => 2]);

        foreach ([route('orders.index'), route('orders.create', $this->project), route('orders.show', $order)] as $url) {
            $this->get($url)->assertOk()->assertDontSee('onclick=', false);
        }

        $this->get(route('orders.show', $order))
            ->assertSee('id="order-form"', false)
            ->assertSee('name="items[0][id]" value="'.$order->items->first()->id.'"', false)
            ->assertSee('data-order-status="design_approve"', false);
    }

    public function test_staff_sees_checklist_without_prices_or_edit_form(): void
    {
        $order = $this->makeOrder(['qty' => 2]);
        $staff = $this->addMember($this->userWithRole(RoleName::Staff));

        $this->actingAs($staff)->get(route('orders.show', $order))->assertOk()
            ->assertSee('data-item-check', false)
            ->assertDontSee('order-form', false)
            ->assertDontSee('Subtotal')
            ->assertDontSee('Rp');
        $this->get(route('orders.index'))->assertOk()->assertDontSee('Buat Pesanan')->assertDontSee('Total');
    }

    public function test_locked_order_hides_every_write_action(): void
    {
        $order = $this->simulation();

        $this->get(route('orders.show', $order))->assertOk()
            ->assertDontSee('order-form', false)
            ->assertDontSee('data-order-status', false);
    }

    public function test_history_shows_status_name_and_reason(): void
    {
        $order = $this->makeOrder(['qty' => 2]);
        $this->send('PATCH', route('orders.status', $order), ['status' => 'design_approve'])->assertOk();
        $this->send('PATCH', route('orders.status', $order), ['status' => 'order_baru', 'reason' => 'Desain direvisi'])->assertOk();

        $this->get(route('orders.show', $order))
            ->assertSee('Status menjadi Design Approve')
            ->assertSee('Status menjadi Order Baru')
            ->assertSee('Desain direvisi');
    }

    public function test_notes_can_be_cleared_and_invoice_marked_as_sent(): void
    {
        $order = $this->makeOrder(['qty' => 2]);
        $order->update(['notes' => 'Lama']);
        $payload = $this->orderPayload();
        unset($payload['items']);

        $this->send('PUT', route('orders.update', $order), ['notes' => '', 'invoice_sent' => '1'] + $payload)->assertOk();
        $sentAt = $order->fresh()->invoice_sent_at;
        $this->assertNotNull($sentAt);
        $this->assertNull($order->fresh()->notes);

        $this->send('PUT', route('orders.update', $order), ['invoice_sent' => '0'] + $payload)->assertOk();
        $this->assertNull($order->fresh()->invoice_sent_at);
    }

    public function test_order_list_sorts_by_allowed_columns_only(): void
    {
        foreach (['Beta', 'Alfa', 'Gama'] as $company) {
            $this->send('POST', route('orders.store'), $this->orderPayload(['company_name' => $company]))->assertCreated();
        }

        $companies = fn (string $sort): array => array_column(
            $this->getJson(route('orders.data', ['sort' => $sort]))->assertOk()->json('data.items'),
            'company_name',
        );

        $this->assertSame(['Alfa', 'Beta', 'Gama'], $companies('company_name'));
        $this->assertSame(['Gama', 'Beta', 'Alfa'], $companies('-company_name'));
        $this->assertSame(['Gama', 'Alfa', 'Beta'], $companies('cancel_reason'));
    }
}
