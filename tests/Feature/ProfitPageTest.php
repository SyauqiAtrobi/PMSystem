<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\RoleName;
use Illuminate\Support\Facades\DB;
use Tests\ScenarioTestCase;

class ProfitPageTest extends ScenarioTestCase
{
    public function test_ac_auth_001_ui_menu_and_tab_are_absent_without_permission(): void
    {
        $this->get(route('projects.show', [$this->project, 'tab' => 'profit']))->assertOk()
            ->assertSee('data-tab="profit"', false)->assertSee('id="profit-content"', false);
        $this->get(route('project-reports.index'))->assertOk()->assertDontSee('onclick=', false);

        $this->actingAs($this->addMember($this->userWithRole(RoleName::Staff)));
        $this->get(route('projects.show', [$this->project, 'tab' => 'profit']))->assertOk()
            ->assertDontSee('data-tab="profit"', false)->assertDontSee('profit-content', false)
            ->assertDontSee(route('project-reports.index'), false);
    }

    public function test_hidden_projects_are_left_out_of_recap_total_and_detail(): void
    {
        $hidden = $this->makeProject('Proyek Rahasia');
        $this->makeExpense(1, 1000, amount: 5000, project: $hidden);
        $this->makeExpense(1, 1000, amount: 3000);
        $this->actingAs($this->addMember($this->userWithRole(RoleName::Staff, grant: [Permission::ReportsProfit, Permission::AmountsView])));

        $this->getJson(route('project-reports.data'))->assertOk()->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.summary.direct_cost', 3000);
        $this->getJson(route('project-reports.show', $hidden))->assertForbidden();
        $this->getJson(route('project-reports.show', $this->project))->assertOk();
    }

    public function test_recap_rows_and_totals_match_the_project_report(): void
    {
        $this->simulation();
        $other = $this->makeProject('Proyek B');
        $this->makeExpense(1, 1000, amount: 51000, project: $other);

        $data = $this->getJson(route('project-reports.data'))->assertOk()->json('data');
        $rows = collect($data['items'])->keyBy('id');

        foreach ([$this->project, $other] as $project) {
            $metrics = $this->metrics($project);
            unset($metrics['details']);
            $this->assertEquals($metrics, array_intersect_key($rows[$project->id], $metrics));
        }

        foreach (['revenue', 'hpp', 'gross_profit', 'direct_cost', 'losses', 'project_result'] as $key) {
            $this->assertEquals($rows->sum($key), $data['summary'][$key], $key);
        }

        $this->assertEquals(36.49, $data['summary']['margin']);
        $this->getJson(route('project-reports.data', ['search' => 'Proyek B']))
            ->assertJsonCount(1, 'data.items')->assertJsonPath('data.summary.revenue', 0)->assertJsonPath('data.summary.margin', null);
        $this->getJson(route('project-reports.data', ['from' => '2020-01-01', 'to' => '2020-01-31']))
            ->assertJsonPath('data.summary.revenue', 0)->assertJsonPath('data.summary.direct_cost', 0);
        $this->getJson(route('project-reports.data', ['from' => 'salah']))->assertStatus(422);
    }

    public function test_recap_query_count_does_not_grow_with_projects(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(route('project-reports.data'))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $count();
        $before = $count();

        foreach (range(1, 10) as $number) {
            $this->makeProject("Proyek {$number}");
        }

        $this->assertSame($before, $count());
    }

    public function test_every_detail_row_links_to_its_source(): void
    {
        $order = $this->simulation();
        $return = $this->findReturn($this->customerReturn($order, 10, 'rusak'));
        $expense = $this->makeExpense(1, 1000, amount: 51000);
        $details = $this->metrics()['details'];

        $this->assertSame([route('orders.show', $order), route('returns.show', $return)], array_column($details['revenue'], 'url'));
        $this->assertContains(route('orders.show', $order), array_column($details['hpp'], 'url'));
        $this->assertNotContains(null, array_column($details['hpp'], 'url'));
        $this->assertContains(route('expenses.show', $expense), array_column($details['direct_cost'], 'url'));
        $this->assertNotEmpty($details['losses']);
        $this->assertNotContains(null, array_column($details['losses'], 'url'));
    }

    public function test_detail_links_follow_permissions(): void
    {
        $this->simulation();
        $this->actingAs($this->addMember($this->userWithRole(
            RoleName::Staff,
            grant: [Permission::ReportsProfit, Permission::AmountsView],
            revoke: [Permission::OrdersView],
        )));

        $this->assertSame([null], array_unique(array_column($this->metrics()['details']['revenue'], 'url')));
    }

    public function test_general_stock_used_by_another_project_counts_there_only(): void
    {
        $lot = $this->makeGeneralLot(5, 60000);
        $user = $this->makeProject('Pemakai');
        $order = $this->makeOrder(['qty' => 5], $user);
        $this->allocate($order->items->first(), $lot, 5)->assertCreated();
        $this->readyToShip($order);
        $this->completeOrder($order)->assertOk();

        $this->assertMetrics(['hpp' => 300000], $user);
        $this->assertMetrics(['hpp' => 0]);
    }
}
