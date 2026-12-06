<?php

namespace Tests\Feature;

use App\Enums\LossStatus;
use App\Enums\Permission;
use App\Enums\RoleName;
use App\Models\Attachment;
use App\Models\LossRecord;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\ScenarioTestCase;

class DamagePageTest extends ScenarioTestCase
{
    /**
     * @param  array<string, mixed>  $data
     */
    private function report(array $data = []): TestResponse
    {
        return $this->send('POST', route('damage-reports.store'), $data + [
            'qty' => 1, 'incident_date' => $this->today(), 'description' => 'Sobek',
        ]);
    }

    private function staff(): User
    {
        return $this->addMember($this->userWithRole(RoleName::Staff));
    }

    public function test_staff_form_has_no_amount_and_no_direct_verification(): void
    {
        $lot = $this->makeLot(5);

        $this->get(route('damage-reports.index'))->assertOk()
            ->assertSee('name="amount"', false)->assertSee('name="verify"', false)
            ->assertSee('tidak dihitung dua kali')->assertSee('data-sort="amount"', false)
            ->assertDontSee('onclick=', false);

        $this->actingAs($this->staff());
        foreach ([route('damage-reports.index'), route('projects.show', $this->project)] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('loss-form', false)->assertSee('lot #'.$lot->id)
                ->assertDontSee('id="loss-amount"', false)->assertDontSee('name="verify"', false);
        }
    }

    public function test_staff_reports_goods_outside_stock_and_admin_fills_the_amount(): void
    {
        $staff = $this->staff();
        $this->actingAs($staff);
        $this->report(['project_id' => $this->project->id])->assertStatus(422)->assertJsonValidationErrors('item_name');
        $id = $this->report(['project_id' => $this->project->id, 'item_name' => 'Meja', 'amount' => 999999, 'verify' => 1])
            ->assertCreated()->json('data.id');
        $loss = LossRecord::query()->findOrFail($id);
        $this->assertEquals(0, $loss->amount);
        $this->assertSame(LossStatus::Dilaporkan, $loss->status);
        $this->send('PATCH', route('losses.verify', $loss), ['amount' => 1000])->assertForbidden();

        $this->actingAs($this->owner);
        $this->get(route('damage-reports.show', $loss))->assertOk()->assertSee('tidak dihitung dua kali');
        $this->send('PATCH', route('losses.verify', $loss))->assertStatus(422)->assertJsonValidationErrors('amount');
        $this->send('PATCH', route('losses.verify', $loss), ['amount' => 75000])->assertOk();
        $this->assertEquals(75000, $loss->fresh()->amount);
        $this->assertEquals(75000, $this->metrics()['losses']);
    }

    public function test_lot_value_ignores_typed_amount_and_admin_sees_the_impact(): void
    {
        $lot = $this->makeLot(5);
        $cost = (float) $lot->unit_cost;
        $id = $this->report(['stock_lot_id' => $lot->id, 'qty' => 2, 'amount' => 1])->assertCreated()->json('data.id');
        $loss = LossRecord::query()->findOrFail($id);

        $this->get(route('damage-reports.show', $loss))->assertOk()
            ->assertSee('turun dari 5 menjadi 3')
            ->assertSee('Rp'.number_format(2 * $cost, 0, ',', '.'));
        $this->send('PATCH', route('losses.verify', $loss), ['amount' => 1])->assertOk();
        $this->assertEquals(2 * $cost, $loss->fresh()->amount);
        $this->assertLot($lot->fresh(), 3, 0);
    }

    public function test_allocated_goods_can_be_reported_but_not_verified(): void
    {
        $lot = $this->makeLot(5);
        $this->allocate($this->makeOrder()->items->first(), $lot, 5)->assertCreated();
        $this->report(['stock_lot_id' => $lot->id, 'qty' => 6])->assertStatus(422)->assertJsonValidationErrors('qty');
        $id = $this->report(['stock_lot_id' => $lot->id])->assertCreated()->json('data.id');

        $this->get(route('damage-reports.show', $id))->assertOk()->assertSee('Lepas alokasi lebih dulu');
        $this->send('PATCH', route('losses.verify', $id))->assertStatus(422);
    }

    public function test_admin_can_report_and_verify_at_once_or_nothing_is_saved(): void
    {
        $lot = $this->makeLot(5);
        $this->report(['stock_lot_id' => $lot->id, 'qty' => 2, 'verify' => 1])->assertCreated();
        $this->assertTrue(LossRecord::query()->sole()->isVerified());
        $this->assertLot($lot->fresh(), 3, 0);

        $this->report(['item_name' => 'Meja', 'verify' => 1])->assertStatus(422)->assertJsonValidationErrors('amount');
        $this->assertDatabaseCount('loss_records', 1);
    }

    public function test_module_lists_only_damages_while_project_lists_every_loss_with_equal_values(): void
    {
        $lot = $this->makeLot(10);
        $this->report(['stock_lot_id' => $lot->id, 'qty' => 2, 'verify' => 1])->assertCreated();
        $this->send('POST', route('inventory.adjust'), ['stock_lot_id' => $lot->id, 'delta' => -1, 'reason' => 'Selisih'])->assertSuccessful();
        $fields = ['code', 'amount', 'status_label', 'voided'];
        $module = $this->getJson(route('damage-reports.data'))->assertOk()->json('data.items');
        $project = $this->getJson(route('projects.losses.index', $this->project))->assertOk()->json('data.items');

        $this->assertCount(1, $module);
        $this->assertCount(2, $project);
        $same = collect($project)->firstWhere('id', $module[0]['id']);
        $this->assertSame(collect($module[0])->only($fields)->all(), collect($same)->only($fields)->all());
    }

    public function test_period_filter_and_hidden_amount_sorting(): void
    {
        foreach (['2026-01-10' => 3000, '2026-02-10' => 1000, '2026-03-10' => 2000] as $date => $amount) {
            $this->report(['item_name' => 'A', 'amount' => $amount, 'incident_date' => $date, 'project_id' => $this->project->id])->assertCreated();
        }
        $dates = fn (array $query) => collect($this->getJson(route('damage-reports.data', $query))->assertOk()->json('data.items'))->pluck('incident_date')->all();

        $this->assertSame(['2026-02-10'], $dates(['from' => '2026-01-11', 'to' => '2026-02-10']));
        $this->assertSame(['2026-02-10', '2026-03-10', '2026-01-10'], $dates(['sort' => 'amount']));
        $this->actingAs($this->staff());
        $this->assertSame(['2026-03-10', '2026-02-10', '2026-01-10'], $dates(['sort' => 'amount']));
    }

    public function test_hidden_projects_are_closed_for_loss_managers_too(): void
    {
        $id = $this->report(['item_name' => 'A', 'amount' => 1000, 'project_id' => $this->project->id])->assertCreated()->json('data.id');
        $outsider = $this->userWithRole(RoleName::Staff, grant: [Permission::LossesManage], revoke: [Permission::DamagesReport]);
        $this->actingAs($outsider);

        $this->get(route('damage-reports.index'))->assertOk();
        $this->getJson(route('damage-reports.data'))->assertOk()->assertJsonCount(0, 'data.items');
        $this->get(route('damage-reports.show', $id))->assertForbidden();
        $this->send('PUT', route('losses.update', $id), ['description' => 'x'])->assertForbidden();
        $this->send('PATCH', route('losses.verify', $id))->assertForbidden();
        $this->send('PATCH', route('losses.reject', $id), ['reason' => 'x'])->assertForbidden();
        $this->send('PATCH', route('losses.void', $id), ['reason' => 'x'])->assertForbidden();
        $this->send('POST', route('damage-reports.attachments.store', $id), ['file' => UploadedFile::fake()->image('x.jpg')])->assertForbidden();
    }

    public function test_photo_is_sent_with_the_report_and_locked_for_reporter_after_review(): void
    {
        Storage::fake('local');
        $lot = $this->makeLot(5);
        $staff = $this->staff();
        $this->actingAs($staff);
        $id = $this->report(['stock_lot_id' => $lot->id, 'file' => UploadedFile::fake()->image('sobek.jpg')])->assertCreated()->json('data.id');
        $photo = Attachment::query()->sole();
        $this->get(route('damage-reports.show', $id))->assertOk()->assertSee('sobek.jpg')->assertDontSee('Rp')->assertDontSee('losses.verify');
        $this->get(route('attachments.show', $photo))->assertOk();
        $more = fn () => $this->send('POST', route('damage-reports.attachments.store', $id), ['file' => UploadedFile::fake()->image('dua.jpg')]);
        $more()->assertCreated();

        $this->actingAs($this->owner)->send('PATCH', route('losses.verify', $id))->assertOk();
        $this->actingAs($staff->fresh());
        $more()->assertForbidden();
        $this->send('DELETE', route('attachments.destroy', $photo))->assertForbidden();
    }

    public function test_rejected_report_cannot_be_voided_and_actions_follow_the_state(): void
    {
        $id = $this->report(['item_name' => 'A', 'amount' => 1000])->assertCreated()->json('data.id');
        $page = fn () => $this->get(route('damage-reports.show', $id))->assertOk();

        $page()->assertSee(route('losses.reject', $id), false)->assertDontSee(route('losses.void', $id), false);
        $this->send('PATCH', route('losses.reject', $id), ['reason' => 'Masih baik'])->assertOk();
        $this->send('PATCH', route('losses.void', $id), ['reason' => 'x'])->assertStatus(422);
        $page()->assertSee('Alasan: Masih baik')->assertDontSee(route('losses.reject', $id), false)->assertDontSee(route('losses.void', $id), false);
    }
}
