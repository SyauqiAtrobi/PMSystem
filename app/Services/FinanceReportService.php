<?php

namespace App\Services;

use App\Enums\LossType;
use App\Enums\MovementType;
use App\Models\Project;
use App\Models\StockAllocation;
use App\Models\StockReturn;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class FinanceReportService
{
    /**
     * Angka laporan satu proyek beserta rinciannya.
     *
     * @return array<string, mixed>
     */
    public function projectMetrics(Project $project, ?string $from = null, ?string $to = null): array
    {
        return $this->metricsFor([$project->id], $from, $to)[$project->id] + [
            'details' => [
                'revenue' => $this->revenueDetails($project->id, $from, $to),
                'hpp' => $this->hppDetails($project->id, $from, $to),
                'direct_cost' => $this->directCostDetails($project->id, $from, $to),
                'deliveries' => $this->deliveryDetails($project->id, $from, $to),
                'losses' => $this->lossDetails($project->id, $from, $to),
            ],
        ];
    }

    /**
     * Seluruh angka laporan proyek. Satu sumber, tanpa rumus kedua di controller.
     * Jumlah query tetap, berapa pun jumlah proyeknya.
     *
     * Rumus bisnis:
     * - Pendapatan di-breakdown: Nilai barang, Ongkir invoice, Tax.
     * - Pengeluaran barang (+ ongkir supplier ke Peytions) = total pengeluaran proyek.
     * - Profit barang = Nilai barang - Pengeluaran barang (+ ongkir supplier).
     * - Selisih ongkir client = Ongkir invoice - Ongkir aktual kurir (multi pengiriman final ke client).
     * - Hasil proyek = Profit barang + Selisih ongkir client - Kerugian.
     *
     * @param  array<int, int>  $projectIds
     * @return array<int, array<string, float|int|null>> id proyek => angka
     */
    public function metricsFor(array $projectIds, ?string $from = null, ?string $to = null): array
    {
        if ($projectIds === []) {
            return [];
        }

        $sum = fn (Builder $query, string $value, string $column = 'project_id'): array => $query
            ->whereIn($column, $projectIds)
            ->groupBy($column)
            ->selectRaw("{$column} as id, SUM({$value}) as total")
            ->pluck('total', 'id')
            ->all();

        $activeOrders = fn (): Builder => DB::table('orders')
            ->whereNull('orders.cancelled_at')
            ->when($from !== null || $to !== null, fn (Builder $q) => $q->where(function (Builder $dateQ) use ($from, $to) {
                $dateExpr = 'COALESCE(orders.completed_at, orders.created_at)';
                if ($from !== null) {
                    $dateQ->whereRaw("{$dateExpr} >= ?", [$from]);
                }
                if ($to !== null) {
                    $dateQ->whereRaw("{$dateExpr} < ?", [Carbon::parse($to)->addDay()->toDateString()]);
                }
            }));

        $goodsExpr = 'CASE WHEN orders.package_price IS NOT NULL AND orders.package_price > 0 THEN orders.package_price * COALESCE(orders.package_qty, 1) ELSE COALESCE((SELECT SUM(oi.qty * oi.unit_price) FROM order_items oi WHERE oi.order_id = orders.id), 0) END';
        $shippingExpr = 'CASE WHEN COALESCE(orders.shipping_cost, 0) > 0 THEN orders.shipping_cost ELSE COALESCE((SELECT SUM(od.customer_shipping_cost) FROM order_deliveries od WHERE od.order_id = orders.id), 0) END';

        $orderItems = $this->activeOrderItems(...);
        $credits = $this->customerCredits(...);
        $cash = fn (string $type): array => $sum(
            DB::table('financial_transactions')->where('type', $type)->whereNull('voided_at')->tap($this->period('transaction_date', $from, $to)),
            'amount',
        );
        $refunds = fn (string $direction): array => $sum(
            DB::table('refunds')->where('direction', $direction)->where('status', 'terealisasi')->tap($this->period('realized_date', $from, $to)),
            'amount',
        );

        $totals = [
            'order_goods' => $sum($activeOrders(), $goodsExpr, 'orders.project_id'),
            'order_shipping' => $sum($activeOrders(), $shippingExpr, 'orders.project_id'),
            'order_tax' => $sum($activeOrders(), 'COALESCE(orders.tax_amount, 0)', 'orders.project_id'),
            'order_value' => $sum(
                DB::table('orders')->whereNull('orders.cancelled_at'),
                "({$goodsExpr}) + ({$shippingExpr}) + COALESCE(orders.tax_amount, 0)",
                'orders.project_id',
            ),
            'client_shipping_actual' => $sum(
                DB::table('order_deliveries')
                    ->join('orders', 'orders.id', '=', 'order_deliveries.order_id')
                    ->whereNull('orders.cancelled_at')
                    ->when($from !== null || $to !== null, fn (Builder $q) => $q->where(function (Builder $dateQ) use ($from, $to) {
                        $dateExpr = 'COALESCE(order_deliveries.shipped_date, orders.completed_at, orders.created_at)';
                        if ($from !== null) {
                            $dateQ->whereRaw("{$dateExpr} >= ?", [$from]);
                        }
                        if ($to !== null) {
                            $dateQ->whereRaw("{$dateExpr} < ?", [Carbon::parse($to)->addDay()->toDateString()]);
                        }
                    })),
                'COALESCE(order_deliveries.actual_shipping_cost, 0)',
                'orders.project_id',
            ),
            'untracked' => $sum($orderItems()->where('order_items.tracks_stock', false), '1', 'orders.project_id'),
            'credit' => $sum($credits()->tap($this->period('return_date', $from, $to)), 'credit_amount'),
            'all_credit' => $sum($credits(), 'credit_amount'),
            'hpp' => $sum($this->hppMovements($from, $to), '-m.qty * m.unit_cost', 'm.project_id'),
            // Pengeluaran langsung proyek (termasuk barang + ongkir supplier - diskon).
            'expenses_single' => $sum(
                DB::table('expenses')->whereNull('voided_at')->whereNotNull('project_id')->tap($this->period('expense_date', $from, $to)),
                'amount',
                'project_id',
            ),
            // Pengeluaran multi-proyek (header project_id NULL, proyek ada di expense_items.project_id).
            'expenses_multi' => $sum(
                DB::table('expense_items')
                    ->join('expenses', 'expenses.id', '=', 'expense_items.expense_id')
                    ->whereNull('expenses.voided_at')
                    ->whereNull('expenses.project_id')
                    ->whereNotNull('expense_items.project_id')
                    ->tap($this->period('expenses.expense_date', $from, $to)),
                'expense_items.qty * expense_items.unit_price',
                'expense_items.project_id',
            ),
            'losses' => $sum(
                DB::table('loss_records')->where('status', 'diverifikasi')->whereNull('voided_at')->tap($this->period('incident_date', $from, $to)),
                'amount',
            ),
            'cash_in' => $cash('masuk'),
            'cash_out' => $cash('keluar'),
            'refund_in' => $refunds('masuk'),
            'refund_out' => $refunds('keluar'),
            'inventory' => $sum(DB::table('stock_lots'), 'qty_on_hand * unit_cost'),
        ];

        $metrics = [];

        foreach ($projectIds as $projectId) {
            $value = fn (string $key): float => round((float) ($totals[$key][$projectId] ?? 0), 2);
            $goodsRevenue = round($value('order_goods') - $value('credit'), 2);
            $shippingRevenue = $value('order_shipping');
            $taxRevenue = $value('order_tax');
            $revenue = round($goodsRevenue + $shippingRevenue + $taxRevenue, 2);

            $purchaseCost = round($value('expenses_single') + $value('expenses_multi'), 2);
            $clientShippingActual = $value('client_shipping_actual');

            $goodsProfit = round($goodsRevenue - $purchaseCost, 2);
            $shippingProfit = round($shippingRevenue - $clientShippingActual, 2);
            $grossProfit = round($goodsProfit + $shippingProfit, 2);
            $projectResult = round($grossProfit - $value('losses'), 2);

            $actualIn = round($value('cash_in') + $value('refund_in'), 2);
            $actualOut = round($purchaseCost + $clientShippingActual + $value('cash_out') + $value('refund_out'), 2);

            $metrics[$projectId] = [
                'order_value' => $value('order_value'),
                'goods_revenue' => $goodsRevenue,
                'shipping_revenue' => $shippingRevenue,
                'tax_revenue' => $taxRevenue,
                'revenue' => $revenue,
                'order_revenue' => $value('order_goods'),
                'return_credit' => $value('credit'),
                'hpp' => $value('hpp'),
                'purchase_cost' => $purchaseCost,
                'direct_cost' => $purchaseCost,
                'goods_profit' => $goodsProfit,
                'client_shipping_actual' => $clientShippingActual,
                'shipping_profit' => $shippingProfit,
                'gross_profit' => $grossProfit,
                'margin' => $this->margin($grossProfit, $goodsRevenue + $shippingRevenue),
                'losses' => $value('losses'),
                'project_result' => $projectResult,
                'actual_in' => $actualIn,
                'actual_out' => $actualOut,
                'cash_difference' => round($actualIn - $actualOut, 2),
                'inventory_value' => $value('inventory'),
                'estimated_revenue' => round($value('order_value') - $value('all_credit'), 2),
                'untracked_items' => (int) $value('untracked'),
            ];
        }

        return $metrics;
    }

    /**
     * Jumlah angka beberapa proyek untuk rekap.
     *
     * @param  array<int, int>  $projectIds
     * @return array<string, float|null>
     */
    public function metricsTotal(array $projectIds, ?string $from = null, ?string $to = null): array
    {
        $metrics = collect($this->metricsFor($projectIds, $from, $to));
        $totals = [];

        foreach ([
            'goods_revenue', 'shipping_revenue', 'tax_revenue', 'revenue',
            'hpp', 'purchase_cost', 'direct_cost', 'goods_profit',
            'client_shipping_actual', 'shipping_profit', 'gross_profit',
            'losses', 'project_result',
        ] as $key) {
            $totals[$key] = round((float) $metrics->sum($key), 2);
        }

        return $totals + ['margin' => $this->margin($totals['gross_profit'], $totals['goods_revenue'] + $totals['shipping_revenue'])];
    }

    private function activeOrderItems(): Builder
    {
        return DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereNull('orders.cancelled_at');
    }

    private function customerCredits(): Builder
    {
        return DB::table('returns')->where('type', 'pelanggan')->where('status', '!=', 'dibatalkan');
    }

    private function margin(float $grossProfit, float $revenue): ?float
    {
        return $revenue > 0 ? round($grossProfit / $revenue * 100, 2) : null;
    }

    /**
     * Batas periode inklusif. Berlaku untuk kolom DATE maupun TIMESTAMP.
     *
     * @return Closure(Builder): void
     */
    private function period(string $column, ?string $from, ?string $to): Closure
    {
        return function (Builder $query) use ($column, $from, $to): void {
            $query
                ->when($from !== null, fn (Builder $query) => $query->where($column, '>=', $from))
                ->when($to !== null, fn (Builder $query) => $query->where($column, '<', Carbon::parse($to)->addDay()->toDateString()));
        };
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function revenueDetails(int $projectId, ?string $from, ?string $to): array
    {
        $returns = DB::table('returns')
            ->join('order_items', 'order_items.id', '=', 'returns.order_item_id')
            ->where('returns.project_id', $projectId)
            ->where('returns.type', 'pelanggan')
            ->where('returns.status', '!=', 'dibatalkan')
            ->where('returns.credit_amount', '>', 0)
            ->tap($this->period('returns.return_date', $from, $to))
            ->selectRaw('returns.code as reference, returns.id as return_id, NULL as order_id, returns.return_date as date, order_items.name, -returns.qty as qty, order_items.unit_price, -returns.credit_amount as amount, -returns.credit_amount as goods_amount, 0 as shipping_amount, 0 as tax_amount')
            ->orderBy('returns.id')
            ->get();

        $goodsExpr = 'CASE WHEN orders.package_price IS NOT NULL AND orders.package_price > 0 THEN orders.package_price * COALESCE(orders.package_qty, 1) ELSE COALESCE((SELECT SUM(oi.qty * oi.unit_price) FROM order_items oi WHERE oi.order_id = orders.id), 0) END';
        $shippingExpr = 'CASE WHEN COALESCE(orders.shipping_cost, 0) > 0 THEN orders.shipping_cost ELSE COALESCE((SELECT SUM(od.customer_shipping_cost) FROM order_deliveries od WHERE od.order_id = orders.id), 0) END';

        return DB::table('orders')
            ->where('orders.project_id', $projectId)
            ->whereNull('orders.cancelled_at')
            ->when($from !== null || $to !== null, fn (Builder $q) => $q->where(function (Builder $dateQ) use ($from, $to) {
                $dateExpr = 'COALESCE(orders.completed_at, orders.created_at)';
                if ($from !== null) {
                    $dateQ->whereRaw("{$dateExpr} >= ?", [$from]);
                }
                if ($to !== null) {
                    $dateQ->whereRaw("{$dateExpr} < ?", [Carbon::parse($to)->addDay()->toDateString()]);
                }
            }))
            ->selectRaw("orders.code as reference, NULL as return_id, orders.id as order_id, DATE(COALESCE(orders.completed_at, orders.created_at)) as date, orders.company_name as name, NULL as qty, NULL as unit_price, ({$goodsExpr}) as goods_amount, ({$shippingExpr}) as shipping_amount, COALESCE(orders.tax_amount, 0) as tax_amount, ({$goodsExpr}) + ({$shippingExpr}) + COALESCE(orders.tax_amount, 0) as amount")
            ->orderByDesc('orders.id')
            ->get()
            ->concat($returns)
            ->map(fn ($row) => (array) $row)
            ->all();
    }

    /**
     * Mutasi pembentuk HPP: pemakaian, retur pelanggan yang kembali, dan pembalik keduanya.
     */
    private function hppMovements(?string $from, ?string $to): Builder
    {
        $types = [MovementType::Issue->value, MovementType::CustomerReturn->value];

        return DB::table('stock_movements as m')
            ->leftJoin('stock_movements as o', 'o.id', '=', 'm.reversal_of_id')
            ->tap($this->period('m.occurred_on', $from, $to))
            ->where(fn (Builder $query) => $query->whereIn('m.type', $types)->orWhereIn('o.type', $types));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function hppDetails(int $projectId, ?string $from, ?string $to): array
    {
        $source = fn (string $alias, string $class): Closure => fn (JoinClause $join) => $join
            ->whereRaw('COALESCE(m.reference_type, o.reference_type) = ?', [$class])
            ->whereRaw("{$alias}.id = COALESCE(m.reference_id, o.reference_id)");

        return $this->hppMovements($from, $to)
            ->where('m.project_id', $projectId)
            ->leftJoin('stock_lots as l', 'l.id', '=', 'm.stock_lot_id')
            ->leftJoin('stock_allocations as a', $source('a', StockAllocation::class))
            ->leftJoin('order_items as i', 'i.id', '=', 'a.order_item_id')
            ->leftJoin('orders', 'orders.id', '=', 'i.order_id')
            ->leftJoin('returns as r', $source('r', StockReturn::class))
            ->selectRaw('m.type, l.name, m.qty, m.unit_cost, -m.qty * m.unit_cost as amount, m.occurred_on as date, orders.id as order_id, r.id as return_id, COALESCE(orders.code, r.code) as reference')
            ->orderBy('m.occurred_on')
            ->orderBy('m.id')
            ->get()
            ->map(fn ($row) => ['type_label' => MovementType::from($row->type)->label()] + (array) $row)
            ->all();
    }

    /**
     * Rincian seluruh pengeluaran barang & ongkir supplier pada proyek ini.
     *
     * @return array<int, array<string, mixed>>
     */
    private function directCostDetails(int $projectId, ?string $from, ?string $to): array
    {
        $single = DB::table('expenses')
            ->where('project_id', $projectId)
            ->whereNull('voided_at')
            ->tap($this->period('expense_date', $from, $to))
            ->selectRaw('id, code as reference, description, expense_date, amount, shipping_cost, discount_amount')
            ->get()
            ->map(fn ($row) => [
                'expense_id' => $row->id,
                'reference' => $row->reference,
                'name' => $row->description,
                'date' => $row->expense_date,
                'amount' => (float) $row->amount,
                'direct' => (float) $row->amount,
            ]);

        $multi = DB::table('expense_items')
            ->join('expenses', 'expenses.id', '=', 'expense_items.expense_id')
            ->whereNull('expenses.voided_at')
            ->whereNull('expenses.project_id')
            ->where('expense_items.project_id', $projectId)
            ->tap($this->period('expenses.expense_date', $from, $to))
            ->selectRaw('expenses.id as expense_id, expenses.code as reference, expense_items.name, expenses.expense_date as date, expense_items.qty, expense_items.unit_price, expense_items.qty * expense_items.unit_price as amount')
            ->get()
            ->map(fn ($row) => [
                'expense_id' => $row->expense_id,
                'reference' => $row->reference,
                'name' => $row->name,
                'date' => $row->date,
                'qty' => (float) $row->qty,
                'unit_price' => (float) $row->unit_price,
                'amount' => round((float) $row->amount, 2),
                'direct' => round((float) $row->amount, 2),
            ]);

        return $single->concat($multi)->all();
    }

    /**
     * Rincian ongkir aktual ke kurir untuk pengiriman final ke client (multi pengiriman).
     *
     * @return array<int, array<string, mixed>>
     */
    private function deliveryDetails(int $projectId, ?string $from, ?string $to): array
    {
        return DB::table('order_deliveries')
            ->join('orders', 'orders.id', '=', 'order_deliveries.order_id')
            ->where('orders.project_id', $projectId)
            ->whereNull('orders.cancelled_at')
            ->when($from !== null || $to !== null, fn (Builder $q) => $q->where(function (Builder $dateQ) use ($from, $to) {
                $dateExpr = 'COALESCE(order_deliveries.shipped_date, orders.completed_at, orders.created_at)';
                if ($from !== null) {
                    $dateQ->whereRaw("{$dateExpr} >= ?", [$from]);
                }
                if ($to !== null) {
                    $dateQ->whereRaw("{$dateExpr} < ?", [Carbon::parse($to)->addDay()->toDateString()]);
                }
            }))
            ->selectRaw('orders.id as order_id, orders.code as reference, order_deliveries.courier_name as name, order_deliveries.tracking_number, order_deliveries.shipped_date as date, order_deliveries.customer_shipping_cost, order_deliveries.actual_shipping_cost as amount')
            ->orderBy('order_deliveries.shipped_date')
            ->orderBy('order_deliveries.id')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function lossDetails(int $projectId, ?string $from, ?string $to): array
    {
        return DB::table('loss_records')
            ->where('project_id', $projectId)
            ->where('status', 'diverifikasi')
            ->whereNull('voided_at')
            ->tap($this->period('incident_date', $from, $to))
            ->selectRaw('id as loss_id, code as reference, type, description as name, amount, incident_date as date')
            ->orderBy('incident_date')
            ->get()
            ->map(fn ($row) => ['type_label' => LossType::from($row->type)->label()] + (array) $row)
            ->all();
    }

    /**
     * @param  array<string, mixed>  $filters  lihat ledgerQuery()
     * @return array<string, float>
     */
    public function cashSummary(array $filters = []): array
    {
        $totals = $this->ledgerQuery($filters)
            ->selectRaw("CONCAT(source, '-', type) as bucket, SUM(amount) as total")
            ->groupBy('source', 'type')
            ->pluck('total', 'bucket');

        $total = fn (string $bucket): float => round((float) ($totals[$bucket] ?? 0), 2);
        $income = round($total('umum-masuk') + $total('refund-masuk'), 2);
        $spend = round($total('proyek-keluar') + $total('umum-keluar') + $total('refund-keluar'), 2);

        return [
            'income' => $income,
            'expense' => $spend,
            'net' => round($income - $spend, 2),
            'project_expenses' => $total('proyek-keluar'),
            'general_expenses' => $total('umum-keluar'),
            'refund_in' => $total('refund-masuk'),
            'refund_out' => $total('refund-keluar'),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters  lihat ledgerQuery()
     */
    public function ledger(array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $sort = (string) ($filters['sort'] ?? '');
        $column = ltrim($sort, '-');

        return $this->ledgerQuery($filters)
            ->when(
                in_array($column, ['code', 'date', 'amount'], true),
                fn (Builder $query) => $query->orderBy($column, str_starts_with($sort, '-') ? 'desc' : 'asc'),
            )
            ->orderByDesc('date')
            ->orderByDesc('code')
            ->paginate($perPage);
    }

    /**
     * Gabungan tiga sumber kas (BR-29). Daftar dan ringkasan memakai query serta filter yang sama.
     * Tanpa `visible_to`, semua proyek ikut dihitung.
     *
     * @param  array{from?: ?string, to?: ?string, project_id?: int|string|null, category_id?: int|string|null, type?: ?string, source?: ?string, search?: ?string, visible_to?: User}  $filters
     */
    private function ledgerQuery(array $filters): Builder
    {
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;
        $search = trim((string) ($filters['search'] ?? ''));
        $visibleTo = $filters['visible_to'] ?? null;

        $expenses = DB::table('expenses')
            ->leftJoin('projects', 'projects.id', '=', 'expenses.project_id')
            ->whereNull('expenses.voided_at')
            ->selectRaw("'proyek' as source, expenses.id, NULL as return_id, expenses.code, expenses.expense_date as date, expenses.amount, expenses.description, expenses.project_id, projects.name as project_name, 'keluar' as type, NULL as category_id, NULL as category_name");

        $transactions = DB::table('financial_transactions')
            ->leftJoin('projects', 'projects.id', '=', 'financial_transactions.project_id')
            ->leftJoin('financial_categories', 'financial_categories.id', '=', 'financial_transactions.category_id')
            ->whereNull('financial_transactions.voided_at')
            ->selectRaw("'umum' as source, financial_transactions.id, NULL as return_id, financial_transactions.code, financial_transactions.transaction_date as date, financial_transactions.amount, financial_transactions.description, financial_transactions.project_id, projects.name as project_name, financial_transactions.type, financial_transactions.category_id, financial_categories.name as category_name");

        $refunds = DB::table('refunds')
            ->leftJoin('projects', 'projects.id', '=', 'refunds.project_id')
            ->where('refunds.status', 'terealisasi')
            ->selectRaw("'refund' as source, refunds.id, refunds.return_id, refunds.code, refunds.realized_date as date, refunds.amount, COALESCE(refunds.notes, 'Refund') as description, refunds.project_id, projects.name as project_name, refunds.direction as type, NULL as category_id, NULL as category_name");

        return DB::query()->fromSub($expenses->unionAll($transactions)->unionAll($refunds), 'ledger')
            ->when($from !== null, fn (Builder $query) => $query->where('date', '>=', $from))
            ->when($to !== null, fn (Builder $query) => $query->where('date', '<=', $to))
            ->when($filters['project_id'] ?? null, fn (Builder $query, $value) => $query->where('project_id', $value))
            ->when($filters['category_id'] ?? null, fn (Builder $query, $value) => $query->where('category_id', $value))
            ->when($filters['type'] ?? null, fn (Builder $query, $value) => $query->where('type', $value))
            ->when($filters['source'] ?? null, fn (Builder $query, $value) => $query->where('source', $value))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('code', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%")))
            ->when($visibleTo !== null, fn (Builder $query) => $query->where(fn (Builder $visible) => $visible
                ->whereNull('project_id')
                ->orWhereIn('project_id', Project::query()->visibleTo($visibleTo)->select('id')->toBase())));
    }

    /**
     * Identitas rekonsiliasi BR-30 per baris pembelian beserta jumlahnya.
     *
     * @return array<string, mixed>
     */
    public function reconciliation(?int $projectId = null): array
    {
        $items = DB::table('expense_items')
            ->join('expenses', 'expenses.id', '=', 'expense_items.expense_id')
            ->whereNull('expenses.voided_at')
            ->when($projectId !== null, fn (Builder $query) => $query->where(function (Builder $q) use ($projectId) {
                $q->where('expense_items.project_id', $projectId)
                    ->orWhere(fn (Builder $fallback) => $fallback->whereNull('expense_items.project_id')->where('expenses.project_id', $projectId));
            }))
            ->orderBy('expense_items.id')
            ->get(['expense_items.id', 'expense_items.name', 'expense_items.qty', 'expense_items.unit_price']);

        $itemIds = $items->pluck('id')->all();
        $lotItems = $this->lotsByExpenseItem($itemIds);
        $lotIds = array_keys($lotItems);

        $byItem = function (Builder $query, string $value, string $key = 'expense_item_id') use ($itemIds): array {
            if ($itemIds === []) {
                return [];
            }

            return $query->whereIn($key, $itemIds)->groupBy($key)->selectRaw("{$key} as id, SUM({$value}) as total")->pluck('total', 'id')->all();
        };
        $byLot = function (Builder $query, string $value, string $key = 'stock_lot_id') use ($lotIds, $lotItems): array {
            if ($lotIds === []) {
                return [];
            }

            $totals = [];

            foreach ($query->whereIn($key, $lotIds)->groupBy($key)->selectRaw("{$key} as id, SUM({$value}) as total")->pluck('total', 'id') as $lotId => $total) {
                $totals[$lotItems[$lotId]] = ($totals[$lotItems[$lotId]] ?? 0) + (float) $total;
            }

            return $totals;
        };

        $received = $byItem(DB::table('goods_receipts')->whereNull('voided_at')->whereNull('return_id'), 'qty');
        $notSent = $byItem(DB::table('returns')->where('is_undelivered', true)->where('status', '!=', 'dibatalkan'), 'qty');
        $inventory = $byLot(DB::table('stock_lots'), 'qty_on_hand * unit_cost', 'id');

        $costTypes = [MovementType::Issue->value, MovementType::CustomerReturn->value];
        $hpp = $byLot(
            DB::table('stock_movements as m')
                ->leftJoin('stock_movements as o', 'o.id', '=', 'm.reversal_of_id')
                ->where(fn (Builder $query) => $query->whereIn('m.type', $costTypes)->orWhereIn('o.type', $costTypes)),
            '-m.qty * m.unit_cost',
            'm.stock_lot_id',
        );
        $adjustmentIn = $byLot(
            DB::table('stock_movements')->where('type', MovementType::Adjustment->value)->where('qty', '>', 0),
            'qty * unit_cost',
        );

        $validLoss = fn () => DB::table('loss_records')->where('loss_records.status', 'diverifikasi')->whereNull('loss_records.voided_at');
        $lotLosses = $byLot($validLoss()->where('type', '!=', LossType::SelisihRetur->value), 'amount');
        $returnLosses = $byItem(
            $validLoss()->join('returns', 'returns.id', '=', 'loss_records.return_id')->where('loss_records.type', LossType::SelisihRetur->value),
            'loss_records.amount',
            'returns.expense_item_id',
        );

        $supplierReturns = fn () => DB::table('returns')->where('returns.type', 'supplier');
        $refundTotal = fn (Builder $query): array => $byItem(
            $query->join('refunds', 'refunds.return_id', '=', 'returns.id')->where('refunds.status', 'terealisasi'),
            'refunds.amount',
            'returns.expense_item_id',
        );
        $openValue = $byItem($supplierReturns()->where('status', 'diproses'), 'qty * unit_cost');
        $openRefunds = $refundTotal($supplierReturns()->where('returns.status', 'diproses'));
        $openReplaced = $byItem(
            $supplierReturns()->where('returns.status', 'diproses')
                ->join('goods_receipts', 'goods_receipts.return_id', '=', 'returns.id')
                ->whereNull('goods_receipts.voided_at'),
            'goods_receipts.qty * returns.unit_cost',
            'returns.expense_item_id',
        );
        $refunds = $refundTotal($supplierReturns());

        $lines = $items->map(function (object $item) use ($received, $notSent, $inventory, $hpp, $adjustmentIn, $lotLosses, $returnLosses, $openValue, $openRefunds, $openReplaced, $refunds): array {
            $value = fn (array $totals): float => (float) ($totals[$item->id] ?? 0);
            $line = [
                'purchase_value' => (float) $item->qty * (float) $item->unit_price,
                'undelivered' => ((float) $item->qty - $value($received) - $value($notSent)) * (float) $item->unit_price,
                'inventory' => $value($inventory),
                'hpp' => $value($hpp),
                'losses' => $value($lotLosses) + $value($returnLosses),
                'supplier_returns_open' => $value($openValue) - $value($openRefunds) - $value($openReplaced),
                'supplier_refunds' => $value($refunds),
                'adjustment_in' => $value($adjustmentIn),
            ];
            $line['difference'] = $line['purchase_value'] + $line['adjustment_in'] - $line['undelivered'] - $line['inventory']
                - $line['hpp'] - $line['losses'] - $line['supplier_returns_open'] - $line['supplier_refunds'];

            return ['expense_item_id' => $item->id, 'name' => $item->name]
                + array_map(fn (float $amount): float => round($amount, 2), $line);
        });

        $total = fn (string $key): float => round((float) $lines->sum($key), 2);

        return [
            'purchase_value' => $total('purchase_value'),
            'undelivered' => $total('undelivered'),
            'inventory' => $total('inventory'),
            'hpp' => $total('hpp'),
            'losses' => $total('losses'),
            'supplier_returns_open' => $total('supplier_returns_open'),
            'supplier_refunds' => $total('supplier_refunds'),
            'adjustment_in' => $total('adjustment_in'),
            'difference' => $total('difference'),
            'balanced' => $lines->every(fn (array $line): bool => abs($line['difference']) < 0.01),
            'lines' => $lines->all(),
        ];
    }

    /**
     * Lot hasil pembelian dan seluruh lot pindahannya.
     *
     * @param  array<int, int>  $itemIds
     * @return array<int, int> id lot => id baris pembelian
     */
    private function lotsByExpenseItem(array $itemIds): array
    {
        if ($itemIds === []) {
            return [];
        }

        $level = DB::table('stock_lots')->whereIn('expense_item_id', $itemIds)->pluck('expense_item_id', 'id')->all();
        $lots = $level;

        while ($level !== []) {
            $children = DB::table('stock_lots')->whereIn('source_lot_id', array_keys($level))->pluck('source_lot_id', 'id')->all();
            $level = array_map(fn (int $sourceId): int => $lots[$sourceId], $children);
            $lots += $level;
        }

        return $lots;
    }

    /**
     * Deret bulanan untuk dashboard, bulan berjalan di akhir. Jumlah query tetap.
     *
     * @return array<int, array{month: string, from: string, to: string, income?: float, expense?: float, sales?: float}>
     */
    public function monthlySeries(User $user, bool $withCash, bool $withSales, int $months = 6): array
    {
        $start = now()->startOfMonth()->subMonths($months - 1);
        $from = $start->toDateString();
        $to = now()->endOfMonth()->toDateString();
        $month = fn (string $column): string => "DATE_FORMAT({$column}, '%Y-%m')";
        $projects = Project::query()->visibleTo($user)->select('id')->toBase();

        $cash = $withCash
            ? $this->ledgerQuery(['from' => $from, 'to' => $to, 'visible_to' => $user])
                ->selectRaw("CONCAT({$month('date')}, type) as bucket, SUM(amount) as total")
                ->groupBy('bucket')
                ->pluck('total', 'bucket')
            : collect();

        $goodsExpr = 'CASE WHEN orders.package_price IS NOT NULL AND orders.package_price > 0 THEN orders.package_price * COALESCE(orders.package_qty, 1) ELSE COALESCE((SELECT SUM(oi.qty * oi.unit_price) FROM order_items oi WHERE oi.order_id = orders.id), 0) END';
        $shippingExpr = 'CASE WHEN COALESCE(orders.shipping_cost, 0) > 0 THEN orders.shipping_cost ELSE COALESCE((SELECT SUM(od.customer_shipping_cost) FROM order_deliveries od WHERE od.order_id = orders.id), 0) END';
        $dateExpr = 'COALESCE(orders.completed_at, orders.created_at)';

        $revenue = $withSales
            ? DB::table('orders')
                ->whereNull('orders.cancelled_at')
                ->whereIn('orders.project_id', $projects)
                ->whereRaw("{$dateExpr} >= ?", [$from])
                ->whereRaw("{$dateExpr} < ?", [Carbon::parse($to)->addDay()->toDateString()])
                ->selectRaw("{$month($dateExpr)} as bucket, SUM(({$goodsExpr}) + ({$shippingExpr}) + COALESCE(orders.tax_amount, 0)) as total")
                ->groupBy('bucket')
                ->pluck('total', 'bucket')
            : collect();
        $credit = $withSales
            ? $this->customerCredits()
                ->whereIn('project_id', $projects)
                ->tap($this->period('return_date', $from, $to))
                ->selectRaw("{$month('return_date')} as bucket, SUM(credit_amount) as total")
                ->groupBy('bucket')
                ->pluck('total', 'bucket')
            : collect();

        return array_map(function (int $index) use ($start, $cash, $revenue, $credit, $withCash, $withSales): array {
            $date = $start->copy()->addMonths($index);
            $key = $date->format('Y-m');

            return [
                'month' => $date->translatedFormat('M Y'),
                'from' => $date->toDateString(),
                'to' => $date->copy()->endOfMonth()->toDateString(),
            ] + ($withSales ? [
                'sales' => round((float) ($revenue[$key] ?? 0) - (float) ($credit[$key] ?? 0), 2),
            ] : []) + ($withCash ? [
                'income' => round((float) ($cash[$key.'masuk'] ?? 0), 2),
                'expense' => round((float) ($cash[$key.'keluar'] ?? 0), 2),
            ] : []);
        }, range(0, $months - 1));
    }
}
