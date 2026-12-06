<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\RoleName;
use App\Models\ActivityLog;
use App\Models\Project;
use App\Services\FinanceReportService;
use Illuminate\Support\Facades\DB;
use Tests\ScenarioTestCase;

class DashboardPageTest extends ScenarioTestCase
{
    /**
     * @return array<string, mixed>
     */
    private function dashboard(): array
    {
        return $this->getJson(route('dashboard.data'))->assertOk()->json('data');
    }

    public function test_ac_dash_001_ui_money_is_not_rendered_without_permission(): void
    {
        $this->get(route('dashboard'))->assertOk()->assertSee('Belum ada transaksi dalam enam bulan terakhir.')->assertDontSee('<canvas', false);
        $this->makeExpense(1, 1234567);
        $page = fn () => $this->get(route('dashboard'))->assertOk()->assertDontSee('onclick=', false);
        $page()->assertSee('data-chart', false)->assertSee('Kas keluar bulan ini')->assertSee('Penjualan bulan ini')->assertSee('Rp1.234.567');

        $this->actingAs($this->addMember($this->userWithRole(RoleName::Staff)));
        $page()->assertDontSee('data-chart', false)->assertDontSee('bulan ini')->assertDontSee('1.234.567')->assertDontSee('Rp');
    }

    public function test_mobile_bottom_bar_lists_only_links_the_user_may_open(): void
    {
        $bar = fn () => $this->get(route('dashboard'))->assertOk()->assertSee('id="bottom-bar"', false)->assertSee('id="bottom-menu"', false);

        $bar()->assertSee('aria-label="Navigasi cepat"', false);
        $page = $this->get(route('dashboard'))->getContent();
        $this->assertStringContainsString('class="bottom-link"', $page);
        $this->assertStringContainsString(route('orders.index'), substr($page, strpos($page, 'id="bottom-bar"')));

        $this->actingAs($this->addMember($this->userWithRole(RoleName::Staff)));
        $staff = $this->get(route('dashboard'))->getContent();
        $bottom = substr($staff, strpos($staff, 'id="bottom-bar"'));
        $bottom = substr($bottom, 0, strpos($bottom, '</nav>'));
        $this->assertStringNotContainsString(route('expenses.index'), $bottom);
    }

    public function test_money_follows_the_permission_of_each_report(): void
    {
        // Peran dipakai bersama antar pengguna, jadi izinnya hanya ditambah dari langkah ke langkah.
        $this->actingAs($this->userWithRole(RoleName::Admin, revoke: [Permission::AmountsView, Permission::ReportsProfit, Permission::FinanceView]));
        $this->assertNull($this->dashboard()['money']);

        $this->actingAs($this->userWithRole(RoleName::Admin, grant: [Permission::AmountsView, Permission::ReportsProfit], revoke: [Permission::FinanceView]));
        $money = $this->dashboard()['money'];
        $this->assertArrayHasKey('sales_month', $money);
        $this->assertArrayNotHasKey('expense_month', $money);
        $this->assertArrayNotHasKey('expense', $money['series'][0]);

        $this->actingAs($this->userWithRole(RoleName::Staff, grant: [Permission::AmountsView, Permission::FinanceView]));
        $money = $this->dashboard()['money'];
        $this->assertArrayNotHasKey('sales_month', $money);
        $this->assertArrayHasKey('expense_month', $money);
    }

    public function test_series_equals_finance_and_profit_reports_for_every_month(): void
    {
        $this->travelTo('2026-01-31 23:30:00');
        $this->makeExpense(1, 1000, amount: 51000);
        $this->addIncome(500000, $this->project)->assertCreated();
        $this->travelTo('2026-02-28 23:30:00');
        $order = $this->simulation();
        $this->travelTo('2026-03-01 00:30:00');
        $this->customerReturn($order, 10, 'rusak')->assertCreated();

        $series = $this->dashboard()['money']['series'];
        $this->assertCount(6, $series);
        $report = app(FinanceReportService::class);

        foreach ($series as $row) {
            $cash = $report->cashSummary(['from' => $row['from'], 'to' => $row['to']]);
            $profit = $report->metricsTotal(Project::query()->pluck('id')->all(), $row['from'], $row['to']);
            $this->assertEquals([$cash['income'], $cash['expense'], $profit['revenue']], [$row['income'], $row['expense'], $row['sales']], $row['month']);
        }

        $this->assertEquals(10000000, $series[4]['sales']);
        $this->assertLessThan(0, $series[5]['sales']);
    }

    public function test_staff_finance_figures_only_cover_visible_projects(): void
    {
        $this->makeExpense(1, 1234567);
        $this->actingAs($this->userWithRole(RoleName::Staff, grant: [Permission::AmountsView, Permission::FinanceView]));
        $this->assertEquals(0, $this->dashboard()['money']['expense_month']);
    }

    public function test_cards_equal_the_lists_they_link_to(): void
    {
        $this->completeOrder($this->simulation());
        $this->makeOrder();
        $this->makeExpense();
        $this->makeProject('Proyek B');
        $cards = $this->dashboard()['cards'];
        $total = fn (string $route, array $query) => $this->getJson(route($route, $query))->assertOk()->json('data.meta.total');

        $this->assertSame($total('projects.data', ['status' => 'berjalan']), $cards['projects_running']);
        $this->assertSame($total('orders.data', ['status' => 'berjalan']), $cards['orders_active']);
        $this->assertSame($total('daily-tasks.data', ['status' => 'terbuka', 'mine' => 1]), $cards['tasks_open']);
        $this->assertSame($total('shipments.data', ['pending' => 1]), $cards['undelivered']);
        $this->assertGreaterThan(0, $cards['undelivered']);
    }

    public function test_sections_without_list_permission_are_hidden(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Staff, revoke: [Permission::OrdersView, Permission::ReceiptsRecord]));
        $data = $this->dashboard();

        $this->assertArrayNotHasKey('orders_active', $data['cards']);
        $this->assertArrayNotHasKey('undelivered', $data['cards']);
        $this->assertNull($data['order_status']);
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Status pesanan');
    }

    public function test_activity_has_labels_without_amounts_and_respects_visibility(): void
    {
        $this->makeExpense(1, 1234567);
        $this->addIncome(7654321, $this->project)->assertCreated();
        $activity = $this->dashboard()['activity'];
        $this->assertSame('Transaksi kas dicatat', $activity[0]['label']);
        $this->assertDoesNotMatchRegularExpression('/1234567|7654321/', json_encode($activity));

        foreach (ActivityLog::query()->get() as $log) {
            $this->assertNotSame($log->event, $log->label());
        }

        $this->actingAs($this->userWithRole(RoleName::Staff));
        $this->assertSame([], $this->dashboard()['activity']);
    }

    public function test_query_count_does_not_grow_with_data(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->dashboard();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $this->makeOrder();
        $this->makeExpense();
        $count();
        $before = $count();

        foreach (['B', 'C', 'D'] as $name) {
            $project = $this->makeProject('Proyek '.$name);
            $this->makeOrder([], $project);
            $this->makeExpense(project: $project);
        }

        $this->assertLessThanOrEqual($before, $count());
        $this->assertLessThanOrEqual(25, $before);
    }
}
