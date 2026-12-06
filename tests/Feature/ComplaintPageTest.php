<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\RoleName;
use App\Models\Complaint;
use Illuminate\Testing\TestResponse;
use Tests\ScenarioTestCase;

class ComplaintPageTest extends ScenarioTestCase
{
    /**
     * @param  array<string, mixed>  $data
     */
    private function complain(array $data = []): TestResponse
    {
        return $this->send('POST', route('projects.complaints.store', $this->project), $data + [
            'complaint_date' => $this->today(), 'description' => 'Jahitan lepas',
        ]);
    }

    public function test_ac_complaint_001_ui_summary_counts_follow_complaints(): void
    {
        $id = $this->complain()->assertCreated()->json('data.id');
        $page = fn () => $this->get(route('projects.show', $this->project))->assertOk();

        $page()->assertSee('Komplain (1)')->assertSee('1 belum selesai')->assertSee('1 komplain belum selesai.');
        $this->send('PUT', route('complaints.update', $id), ['status' => 'selesai', 'resolution' => 'Dijahit ulang'])->assertOk();
        $page()->assertSee('Komplain (1)')->assertSee('0 belum selesai')->assertDontSee('1 komplain belum selesai.');
        $this->assertDatabaseHas('activity_logs', ['event' => 'complaint.updated', 'subject_id' => $id, 'project_id' => $this->project->id]);
    }

    public function test_form_follows_permission_and_project_lock(): void
    {
        $page = fn () => $this->get(route('projects.show', $this->project))->assertOk();
        $page()->assertSee('id="complaint-form"', false)->assertSee('data-complaint-create', false);

        $this->send('POST', route('projects.complete', $this->project))->assertOk();
        $page()->assertSee('project-complaints')->assertDontSee('complaint-form', false);
        $this->send('POST', route('projects.reopen', $this->project), ['reason' => 'Koreksi'])->assertOk();

        $this->actingAs($this->addMember($this->userWithRole(RoleName::Staff)));
        $page()->assertSee('project-complaints')->assertDontSee('complaint-form', false);
        $this->complain()->assertForbidden();
    }

    public function test_hidden_project_complaints_cannot_be_read_or_changed(): void
    {
        $id = $this->complain()->assertCreated()->json('data.id');
        $this->actingAs($this->userWithRole(RoleName::Staff, grant: [Permission::ComplaintsManage]));

        $this->getJson(route('projects.complaints.index', $this->project))->assertForbidden();
        $this->complain()->assertForbidden();
        $this->send('PUT', route('complaints.update', $id), ['status' => 'ditangani'])->assertForbidden();
        $this->assertSame('baru', Complaint::query()->findOrFail($id)->status);
    }

    public function test_order_must_belong_to_the_project_and_link_follows_permission(): void
    {
        $order = $this->makeOrder();
        $foreign = $this->makeOrder([], $this->makeProject('Proyek B'));

        $this->complain(['order_id' => $foreign->id])->assertStatus(422)->assertJsonValidationErrors('order_id');
        $this->complain(['order_id' => $order->id])->assertCreated();
        $list = fn () => $this->getJson(route('projects.complaints.index', $this->project))->assertOk();
        $list()->assertJsonPath('data.items.0.order_url', route('orders.show', $order));

        $this->actingAs($this->addMember($this->userWithRole(RoleName::Staff, revoke: [Permission::OrdersView])));
        $list()->assertJsonPath('data.items.0.order', $order->code)->assertJsonPath('data.items.0.order_url', null);
    }

    public function test_list_is_filtered_sorted_and_paginated(): void
    {
        $this->complain(['complaint_date' => '2026-01-10', 'description' => 'Warna pudar'])->assertCreated();
        $this->complain(['complaint_date' => '2026-02-10', 'status' => 'selesai', 'resolution' => 'Diganti'])->assertCreated();
        $dates = fn (array $query) => collect($this->getJson(route('projects.complaints.index', [$this->project] + $query))->assertOk()->json('data.items'))
            ->pluck('complaint_date')->all();

        $this->assertSame(['2026-02-10', '2026-01-10'], $dates([]));
        $this->assertSame(['2026-01-10', '2026-02-10'], $dates(['sort' => 'complaint_date']));
        $this->assertSame(['2026-02-10'], $dates(['status' => 'selesai']));
        $this->assertSame(['2026-01-10'], $dates(['search' => 'pudar']));
        $this->getJson(route('projects.complaints.index', [$this->project, 'per_page' => 10]))->assertStatus(422);
    }
}
