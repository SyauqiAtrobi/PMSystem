<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\RoleName;
use App\Models\Attachment;
use App\Models\FinancialCategory;
use App\Models\FinancialTransaction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\ScenarioTestCase;

class FinancePageTest extends ScenarioTestCase
{
    private function category(string $type = 'masuk'): FinancialCategory
    {
        return FinancialCategory::query()->create(['name' => 'Kategori '.uniqid(), 'type' => $type, 'is_active' => true]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function payload(array $data = []): array
    {
        return $data + [
            'type' => 'masuk', 'category_id' => $data['category_id'] ?? $this->category($data['type'] ?? 'masuk')->id,
            'transaction_date' => $this->today(), 'amount' => '5000', 'description' => 'Uang muka',
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function record(array $data = []): TestResponse
    {
        return $this->send('POST', route('financial-transactions.store'), $this->payload($data));
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function ledger(array $query = []): TestResponse
    {
        return $this->getJson(route('financial-reports.data', $query))->assertOk();
    }

    public function test_forms_are_shown_only_to_finance_managers(): void
    {
        $this->get(route('financial-reports.index'))->assertOk()
            ->assertSee('id="finance-form"', false)->assertSee('id="category-form"', false)
            ->assertSee(route('expenses.create'), false)->assertDontSee('onclick=', false);

        $this->actingAs($this->userWithRole(RoleName::Admin, grant: [Permission::FinanceView, Permission::AmountsView], revoke: [Permission::FinanceManage]));
        $this->get(route('financial-reports.index'))->assertOk()
            ->assertDontSee('finance-form', false)->assertDontSee('category-form', false);
        $this->record()->assertForbidden();
    }

    public function test_ac_finance_001_ui_rows_from_other_modules_link_to_source_and_are_not_editable(): void
    {
        $expense = $this->makeExpense(1, 1000);
        $this->record()->assertCreated();
        $rows = collect($this->ledger()->json('data.items'))->keyBy('source');

        $this->assertSame(route('expenses.show', $expense), $rows['proyek']['source_url']);
        $this->assertFalse($rows['proyek']['can_edit']);
        $this->assertNull($rows['umum']['source_url']);
        $this->assertTrue($rows['umum']['can_edit']);
    }

    public function test_ac_finance_004_ui_cards_follow_every_table_filter(): void
    {
        $this->makeExpense(1, 1000);
        $this->record(['amount' => '2000', 'project_id' => $this->project->id])->assertCreated();
        $this->record(['amount' => '4000', 'type' => 'keluar', 'description' => 'Sewa kantor'])->assertCreated();

        foreach ([
            [['source' => 'proyek'], 0, 1000], [['source' => 'umum'], 2000, 4000], [['type' => 'masuk'], 2000, 0],
            [['search' => 'sewa'], 0, 4000], [['project_id' => $this->project->id], 2000, 1000],
            [['from' => '2020-01-01', 'to' => '2020-01-31'], 0, 0],
        ] as [$filter, $income, $expense]) {
            $data = $this->ledger($filter)->json('data');
            $rows = collect($data['items']);
            $this->assertEquals([$income, $expense], [$data['summary']['income'], $data['summary']['expense']], json_encode($filter));
            $this->assertEquals([$income, $expense], [$rows->where('type', 'masuk')->sum('amount'), $rows->where('type', 'keluar')->sum('amount')]);
        }

        $this->assertEquals([1000, 2000, 4000], collect($this->ledger(['sort' => 'amount'])->json('data.items'))->pluck('amount')->all());
        $this->getJson(route('financial-reports.data', ['from' => 'bukan-tanggal']))->assertStatus(422);
    }

    public function test_income_can_be_linked_to_an_order_of_the_same_project(): void
    {
        $order = $this->makeOrder();
        $other = $this->makeProject('Proyek B');

        $this->record(['project_id' => $other->id, 'order_id' => $order->id])->assertStatus(422)->assertJsonValidationErrors('order_id');
        $this->record(['order_id' => $order->id])->assertStatus(422)->assertJsonValidationErrors('order_id');
        $this->record(['project_id' => $this->project->id, 'order_id' => $order->id])->assertCreated();
        $this->ledger()->assertJsonPath('data.items.0.order', $order->code)->assertJsonPath('data.items.0.creator', $this->owner->name);
    }

    public function test_changing_income_to_expense_clears_project_and_order(): void
    {
        $order = $this->makeOrder();
        $id = $this->record(['project_id' => $this->project->id, 'order_id' => $order->id])->assertCreated()->json('data.id');

        $this->send('PUT', route('financial-transactions.update', $id), $this->payload(['type' => 'keluar', 'amount' => '7000']))->assertOk();
        $this->assertDatabaseHas('financial_transactions', ['id' => $id, 'type' => 'keluar', 'project_id' => null, 'order_id' => null, 'amount' => 7000]);
        $this->assertDatabaseHas('activity_logs', ['event' => 'finance.updated', 'subject_id' => $id]);
    }

    public function test_inactive_category_is_only_kept_on_existing_transactions(): void
    {
        $category = $this->category();
        $id = $this->record(['category_id' => $category->id])->assertCreated()->json('data.id');
        $this->send('PUT', route('financial-categories.update', $category), ['name' => 'Lama', 'is_active' => 0])->assertOk();

        $this->record(['category_id' => $category->id])->assertStatus(422)->assertJsonValidationErrors('category_id');
        $this->send('PUT', route('financial-transactions.update', $id), $this->payload(['category_id' => $category->id]))->assertOk();
        $this->ledger(['category_id' => $category->id])->assertJsonPath('data.items.0.category', 'Lama');
    }

    public function test_proof_is_stored_and_locked_after_void(): void
    {
        Storage::fake('local');
        $this->record(['file' => UploadedFile::fake()->createWithContent('x.exe', 'MZ')])->assertStatus(422)->assertJsonValidationErrors('file');
        $id = $this->record(['file' => UploadedFile::fake()->image('bukti.jpg')])->assertCreated()->json('data.id');
        $proof = Attachment::query()->sole();
        $this->ledger()->assertJsonPath('data.items.0.files.0.name', 'bukti.jpg');
        $this->get(route('attachments.show', $proof))->assertOk();

        $void = fn () => $this->send('PATCH', route('financial-transactions.void', $id), ['reason' => 'Salah']);
        $void()->assertOk();
        $void()->assertForbidden();
        $this->send('DELETE', route('attachments.destroy', $proof))->assertForbidden();
        $this->send('PUT', route('financial-transactions.update', $id), $this->payload())->assertForbidden();
        $this->ledger()->assertJsonCount(0, 'data.items')->assertJsonPath('data.summary.income', 0);
        $this->assertDatabaseHas('activity_logs', ['event' => 'finance.voided', 'subject_id' => $id]);
    }

    public function test_hidden_projects_are_left_out_of_rows_totals_and_forms(): void
    {
        $hidden = $this->makeProject('Proyek Rahasia');
        $this->makeExpense(1, 1000);
        $this->makeExpense(1, 2000, project: $hidden);
        $id = $this->record(['project_id' => $hidden->id])->assertCreated()->json('data.id');
        $this->record(['amount' => '300'])->assertCreated();
        $staff = $this->addMember($this->userWithRole(RoleName::Staff, grant: [Permission::FinanceView, Permission::FinanceManage, Permission::AmountsView]));
        $this->actingAs($staff);

        $this->get(route('financial-reports.index'))->assertOk()->assertDontSee('Proyek Rahasia');
        $data = $this->ledger()->assertJsonCount(2, 'data.items')->json('data');
        $this->assertEquals([300, 1000], [$data['summary']['income'], $data['summary']['expense']]);
        $this->getJson(route('financial-reports.summary'))->assertJsonPath('data.income', 300);
        $this->assertNull(collect($data['items'])->firstWhere('source', 'proyek')['source_url']);
        $this->record(['project_id' => $hidden->id])->assertStatus(422)->assertJsonValidationErrors('project_id');
        $this->send('PUT', route('financial-transactions.update', $id), $this->payload())->assertForbidden();
        $this->send('PATCH', route('financial-transactions.void', $id), ['reason' => 'x'])->assertForbidden();
        $this->assertNull(FinancialTransaction::query()->findOrFail($id)->voided_at);
    }
}
