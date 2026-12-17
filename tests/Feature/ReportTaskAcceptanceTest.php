<?php

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Models\DailyTask;
use App\Models\FinancialCategory;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\ScenarioTestCase;

class ReportTaskAcceptanceTest extends ScenarioTestCase
{
    public function test_ac_profit_001_simulation_8_6_before_return(): void
    {
        $this->simulation();

        $this->assertMetrics([
            'order_value' => 10000000, 'revenue' => 10000000, 'hpp' => 6000000, 'gross_profit' => 3700000,
            'margin' => 37, 'inventory_value' => 300000, 'direct_cost' => 6300000, 'project_result' => 3700000,
        ]);
    }

    public function test_ac_profit_002_no_completed_order_shows_zero_and_separate_estimate(): void
    {
        $this->makeOrder();

        $this->assertMetrics(['revenue' => 10000000, 'margin' => 100, 'estimated_revenue' => 10000000]);
    }

    public function test_ac_profit_003_untracked_items_are_counted_for_warning(): void
    {
        $order = $this->makeOrder(['name' => 'Jasa desain', 'qty' => 1, 'tracks_stock' => false]);
        $this->readyToShip($order);
        $this->completeOrder($order)->assertOk();

        $this->assertMetrics(['untracked_items' => 1, 'revenue' => 100000, 'hpp' => 0]);
    }

    public function test_ac_profit_004_details_sum_exactly_to_each_figure(): void
    {
        $order = $this->simulation();
        $this->send('POST', route('orders.reopen', $order), ['reason' => 'Koreksi'])->assertOk();
        $this->completeOrder($order)->assertOk();
        $this->customerReturn($order, 10, 'rusak')->assertCreated();
        $cancelled = $this->customerReturn($order, 5, 'layak_stok')->assertCreated()->json('data.id');
        $this->send('PATCH', route('returns.cancel', $cancelled), ['reason' => 'Salah'])->assertOk();
        $this->makeExpense(1, 1000, amount: 51000);

        $metrics = $this->metrics();
        $this->assertEquals([9000000, 5400000, 6351000, 600000], [
            $metrics['revenue'], $metrics['hpp'], $metrics['direct_cost'], $metrics['losses'],
        ]);

        foreach (['revenue' => 'amount', 'hpp' => 'amount', 'direct_cost' => 'direct', 'losses' => 'amount'] as $figure => $column) {
            $this->assertEquals($metrics[$figure], array_sum(array_column($metrics['details'][$figure], $column)), $figure);
        }
    }

    public function test_ac_finance_001_project_expense_appears_once_labelled_project(): void
    {
        $this->makeExpense(1, 1000000);

        $this->getJson(route('financial-reports.data'))->assertOk()->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.source_label', 'Proyek')->assertJsonPath('data.items.0.amount', 1000000);
        $this->getJson(route('financial-reports.summary'))->assertJsonPath('data.expense', 1000000);
    }

    public function test_ac_finance_002_general_expense_with_project_is_rejected(): void
    {
        $category = FinancialCategory::query()->create(['name' => 'Sewa', 'type' => 'keluar', 'is_active' => true]);

        $this->send('POST', route('financial-transactions.store'), [
            'type' => 'keluar', 'category_id' => $category->id, 'project_id' => $this->project->id,
            'transaction_date' => $this->today(), 'amount' => '1000', 'description' => 'Sewa',
        ])->assertStatus(422)->assertJsonPath('errors.project_id.0', 'Pengeluaran proyek dicatat lewat modul Pengeluaran.');

        $this->assertDatabaseCount('financial_transactions', 0);
    }

    public function test_ac_finance_003_down_payment_is_cash_not_revenue(): void
    {
        $this->makeOrder();
        $id = $this->addIncome(5000000, $this->project)->assertCreated()->json('data.id');

        $this->assertEquals(5000000, $this->cash()['income']);
        $this->assertMetrics(['actual_in' => 5000000, 'revenue' => 10000000]);

        $this->send('PATCH', route('financial-transactions.void', $id), ['reason' => 'Transfer batal'])->assertOk();
        $this->assertDatabaseHas('financial_transactions', ['id' => $id, 'void_reason' => 'Transfer batal', 'voided_by' => $this->owner->id]);
        $this->assertEquals(0, $this->cash()['income']);
    }

    public function test_ac_finance_004_list_and_totals_use_the_same_filter(): void
    {
        $other = $this->makeProject('Proyek B');
        $this->makeExpense(1, 1000);
        $this->makeExpense(1, 2000, project: $other);
        $this->addIncome(4000, $this->project)->assertCreated();
        $this->addIncome(8000, $other)->assertCreated();
        $this->travelTo(now()->subMonths(2));
        $this->makeExpense(1, 16000);
        $this->addIncome(32000)->assertCreated();
        $this->travelBack();

        $category = FinancialCategory::query()->orderBy('id')->firstOrFail()->id;
        $today = $this->today();
        $past = now()->subMonth()->toDateString();

        foreach ([
            [[], 44000, 19000], [['project_id' => $this->project->id], 4000, 17000], [['category_id' => $category], 4000, 0],
            [['from' => $today, 'to' => $today], 12000, 3000], [['to' => $past], 32000, 16000],
            [['from' => $today, 'project_id' => $other->id], 8000, 2000],
        ] as [$filter, $income, $expense]) {
            $rows = collect($this->getJson(route('financial-reports.data', $filter))->assertOk()->json('data.items'));
            $summary = $this->getJson(route('financial-reports.summary', $filter))->assertOk()->json('data');

            $this->assertEquals([$income, $expense], [$summary['income'], $summary['expense']], json_encode($filter));
            $this->assertEquals([$income, $expense], [
                $rows->where('type', 'masuk')->sum('amount'), $rows->where('type', 'keluar')->sum('amount'),
            ], json_encode($filter));
        }
    }

    private function assignTask(User $assignee): DailyTask
    {
        $id = $this->send('POST', route('daily-tasks.store'), [
            'title' => 'Potong kain', 'assignee_id' => $assignee->id, 'task_date' => $this->today(),
            'deadline' => now()->addDay()->toDateTimeString(), 'priority' => 'normal',
        ])->assertCreated()->json('data.id');

        return DailyTask::query()->findOrFail($id);
    }

    public function test_ac_task_001_assigned_task_appears_in_my_tasks(): void
    {
        $staff = $this->userWithRole(RoleName::Staff);
        $this->actingAs($this->userWithRole(RoleName::Admin));
        $task = $this->assignTask($staff);

        $this->actingAs($staff);
        $this->getJson(route('daily-tasks.data', ['mine' => 1]))->assertOk()
            ->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.id', $task->id);
    }

    public function test_ac_task_002_other_staff_cannot_change_the_task(): void
    {
        $task = $this->assignTask($this->userWithRole(RoleName::Staff));
        $this->actingAs($this->userWithRole(RoleName::Staff));

        $this->getJson(route('daily-tasks.show', $task))->assertForbidden();
        $this->send('PATCH', route('daily-tasks.progress', $task), ['status' => 'selesai'])->assertForbidden();
        $this->send('POST', route('daily-tasks.notes', $task), ['note' => 'x'])->assertForbidden();
        $this->send('PUT', route('daily-tasks.update', $task), [])->assertForbidden();
        $this->assertSame('belum_dikerjakan', $task->fresh()->status->value);
    }

    public function test_ac_task_003_assignee_finishes_with_photo_and_note(): void
    {
        Storage::fake('local');
        $staff = $this->userWithRole(RoleName::Staff);
        $task = $this->assignTask($staff);
        $this->actingAs($staff);
        $photo = UploadedFile::fake()->createWithContent('foto.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
        ));

        $this->send('POST', route('daily-tasks.notes', $task), ['note' => 'Sudah dipotong'])->assertCreated();
        $this->send('POST', route('daily-tasks.attachments', $task), ['file' => $photo])->assertCreated();
        $this->send('PATCH', route('daily-tasks.progress', $task), ['status' => 'selesai', 'progress' => 40])->assertOk();

        $detail = $this->getJson(route('daily-tasks.show', $task))->assertOk()->json('data');
        $this->assertSame(100, $detail['task']['progress']);
        $this->assertNotNull($detail['task']['completed_at']);
        $this->assertSame('Sudah dipotong', $detail['notes'][0]['note']);
        $this->assertCount(1, $detail['attachments']);

        $reopen = ['status' => 'dikerjakan', 'progress' => 50];
        $this->send('PATCH', route('daily-tasks.progress', $task), $reopen)->assertStatus(422);
        $this->actingAs($this->owner);
        $this->send('PATCH', route('daily-tasks.progress', $task), $reopen)->assertOk();
        $this->assertNull($task->fresh()->completed_at);
    }

    public function test_ac_dash_001_staff_sees_no_money_and_owner_sees_report_figures(): void
    {
        $this->makeExpense(1, 1234567);
        $this->addIncome(7654321, $this->project)->assertCreated();
        $month = ['from' => now()->startOfMonth()->toDateString(), 'to' => now()->endOfMonth()->toDateString()];
        $summary = $this->getJson(route('financial-reports.summary', $month))->json('data');

        $money = $this->getJson(route('dashboard.data'))->assertOk()->json('data.money');
        $this->assertEquals([7654321, 1234567], [$money['income_month'], $money['expense_month']]);
        $this->assertEquals([$summary['income'], $summary['expense']], [$money['income_month'], $money['expense_month']]);

        $this->actingAs($this->addMember($this->userWithRole(RoleName::Staff)));
        $response = $this->getJson(route('dashboard.data'))->assertOk()->assertJsonPath('data.money', null);
        $this->assertDoesNotMatchRegularExpression('/1234567|7654321/', $response->getContent());
    }

    public function test_br_028_profit_period_uses_the_date_of_each_event(): void
    {
        $this->travelTo('2026-01-10 23:30:00');
        $project = $this->project = $this->makeProject('Proyek Periode');
        $this->makeExpense(1, 1000, amount: 51000);
        $this->addIncome(500000, $project)->assertCreated();
        $this->travelTo('2026-02-28 23:30:00');
        $order = $this->simulation();
        $this->travelTo('2026-03-01 00:30:00');
        $this->customerReturn($order, 10, 'rusak')->assertCreated();

        $cases = [
            [[], 9000000, 5400000, 6351000, 600000, 500000, 6351000],
            [['from' => '2026-01-01', 'to' => '2026-01-31'], 0, 0, 51000, 0, 500000, 51000],
            [['from' => '2026-02-01', 'to' => '2026-02-28'], 10000000, 6000000, 6300000, 0, 0, 6300000],
            [['from' => '2026-03-01'], -1000000, -600000, 0, 600000, 0, 0],
        ];

        foreach ($cases as [$period, $revenue, $hpp, $direct, $losses, $in, $out]) {
            $metrics = $this->getJson(route('project-reports.show', ['project' => $project] + $period))->assertOk()->json('data.metrics');
            $this->assertEquals(
                [$revenue, $hpp, $direct, $losses, $in, $out],
                [$metrics['revenue'], $metrics['hpp'], $metrics['direct_cost'], $metrics['losses'], $metrics['actual_in'], $metrics['actual_out']],
                json_encode($period),
            );
            $this->assertEquals(9000000, $metrics['estimated_revenue']);

            foreach (['revenue' => 'amount', 'hpp' => 'amount', 'direct_cost' => 'direct', 'losses' => 'amount'] as $figure => $column) {
                $this->assertEquals($metrics[$figure], array_sum(array_column($metrics['details'][$figure], $column)), $figure);
            }

            $row = collect($this->getJson(route('project-reports.data', $period))->assertOk()->json('data.items'))->firstWhere('id', $project->id);
            $this->assertEquals([$revenue, $hpp], [$row['revenue'], $row['hpp']]);
        }

        $this->getJson(route('project-reports.show', ['project' => $project, 'from' => 'kemarin']))->assertStatus(422);
    }
}
