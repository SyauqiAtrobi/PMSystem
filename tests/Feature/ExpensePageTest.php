<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\RoleName;
use App\Models\Attachment;
use App\Models\Role;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\ScenarioTestCase;

class ExpensePageTest extends ScenarioTestCase
{
    public function test_expense_pages_render_without_inline_handlers(): void
    {
        $expense = $this->makeExpense(5, orderItem: $this->makeOrder()->items->first());

        foreach ([route('expenses.index'), route('expenses.create'), route('expenses.show', $expense), route('projects.show', $this->project)] as $url) {
            $this->get($url)->assertOk()->assertDontSee('onclick=', false);
        }

        $this->get(route('expenses.show', $expense))
            ->assertSee('name="items[0][id]" value="'.$expense->items->first()->id.'"', false)
            ->assertSee('data-expense-void', false);
    }

    public function test_receipt_photo_is_stored_with_the_expense(): void
    {
        Storage::fake('local');
        $payload = [
            'project_id' => $this->project->id, 'expense_date' => $this->today(), 'amount' => '1000', 'description' => 'Ongkir',
        ];

        $this->send('POST', route('expenses.store'), $payload + ['file' => UploadedFile::fake()->create('nota.exe', 10)])
            ->assertStatus(422)->assertJsonValidationErrors('file');
        $this->assertDatabaseCount('expenses', 0);

        $this->send('POST', route('expenses.store'), $payload + ['file' => UploadedFile::fake()->image('nota.png')])->assertCreated();
        Storage::disk('local')->assertExists(Attachment::query()->sole()->disk_path);
    }

    public function test_list_summary_follows_filters_and_skips_voided_expenses(): void
    {
        $this->makeExpense(2, 1000, amount: 2500);
        $this->makeExpense(1, 1000, project: $this->makeProject('Proyek Lain'));
        $voided = $this->makeExpense(1, 9000);
        $this->send('PATCH', route('expenses.void', $voided), ['reason' => 'Ganda'])->assertOk();

        $this->getJson(route('expenses.data', ['project_id' => $this->project->id, 'voided' => 'all']))->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.summary.amount', 2500)
            ->assertJsonPath('data.summary.direct_cost', 500);
        $this->getJson(route('expenses.data', ['to' => '2000-01-01']))->assertJsonPath('data.summary.amount', 0);
    }

    public function test_suggestion_subtracts_goods_already_bought_but_not_arrived(): void
    {
        $item = $this->makeOrder()->items->first();
        $purchase = $this->makeExpense(50, 1000, $item)->items->first();
        $this->receive($purchase, 20)->assertCreated();

        $this->getJson(route('order-items.suggestion', $item))->assertOk()
            ->assertJsonPath('data.need', 80)
            ->assertJsonPath('data.incoming', 30)
            ->assertJsonPath('data.suggested', 55);

        $this->makeExpense(200, 1000, $item);
        $this->getJson(route('order-items.suggestion', $item))->assertJsonPath('data.suggested', 0);
    }

    public function test_suggestion_counts_reserve_that_has_already_arrived(): void
    {
        $item = $this->makeOrder()->items->first();
        $this->receive($this->makeExpense(103, 1000, $item)->items->first(), 103)->assertCreated();

        $this->getJson(route('order-items.suggestion', $item))->assertOk()
            ->assertJsonPath('data.need', 0)
            ->assertJsonPath('data.reserve_covered', 3)
            ->assertJsonPath('data.suggested', 2);

        $this->receive($this->makeExpense(2, 1000, $item)->items->first(), 2)->assertCreated();
        $this->getJson(route('order-items.suggestion', $item))->assertJsonPath('data.suggested', 0);
    }

    public function test_staff_with_expense_permission_is_limited_to_own_projects_and_sees_no_amounts(): void
    {
        $hidden = $this->makeExpense(3, 1234567);
        $item = $this->makeOrder()->items->first();
        $staff = $this->userWithRole(RoleName::Staff);
        Role::query()->findOrFail($staff->role_id)->permissions()->create(['permission' => Permission::ExpensesManage->value]);
        $staff = $staff->fresh();

        $this->actingAs($staff);
        $this->getJson(route('expenses.data'))->assertOk()->assertJsonCount(0, 'data.items')->assertJsonMissingPath('data.summary');
        $this->get(route('expenses.show', $hidden))->assertForbidden();
        $this->get(route('expenses.create'))->assertForbidden();
        $this->getJson(route('order-items.suggestion', $item))->assertForbidden();
        $this->send('PATCH', route('expenses.void', $hidden), ['reason' => 'x'])->assertForbidden();
        $this->send('POST', route('expenses.store'), [
            'project_id' => $this->project->id, 'expense_date' => $this->today(), 'amount' => '1', 'description' => 'x',
        ])->assertForbidden();

        $this->addMember($staff);
        $this->actingAs($staff->fresh())->get(route('expenses.show', $hidden))->assertOk()
            ->assertDontSee('1.234.567')->assertDontSee('1234567')->assertDontSee('expense-form', false);
        $this->get(route('projects.show', $this->project))->assertOk()->assertDontSee('Biaya langsung');
    }
}
