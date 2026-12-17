<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\RoleName;
use App\Models\Order;
use App\Models\Project;
use App\Models\StockLot;
use App\Models\User;
use App\Services\OrderService;
use App\Services\PurchaseService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Dua proses PHP terpisah terhadap MariaDB. Proses tes memegang kunci baris lebih dulu agar keduanya pasti bertumpuk.
 */
class ConcurrencyAcceptanceTest extends TestCase
{
    use DatabaseTruncation;

    /**
     * @var array<int, Process>
     */
    private array $workers = [];

    protected function tearDown(): void
    {
        foreach ($this->workers as $worker) {
            $worker->stop(0);
        }

        if (DB::transactionLevel() > 0) {
            DB::rollBack(0);
        }

        $this->truncateDatabaseTables();

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function startRequest(User $user, string $method, string $url, array $data, ?string $token = null): Process
    {
        $worker = new Process([PHP_BINARY, base_path('tests/concurrent-request.php')], base_path(), [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'pmsystem_test',
            'CACHE_STORE' => 'database', 'SESSION_DRIVER' => 'array',
        ], json_encode([
            'user_id' => $user->id, 'method' => $method, 'url' => $url, 'data' => $data,
            'token' => $token ?? Str::uuid()->toString(),
        ]), 60);
        $worker->start();

        return $this->workers[] = $worker;
    }

    private function waitUntil(callable $condition, string $message): void
    {
        $deadline = microtime(true) + 30;

        while (! $condition()) {
            if (microtime(true) > $deadline) {
                $output = implode("\n", array_map(fn (Process $worker) => $worker->getOutput().$worker->getErrorOutput(), $this->workers));
                $this->fail($message."\n".$output);
            }

            usleep(250000);
        }
    }

    private function waitForBlockedWorkers(int $count): void
    {
        $this->waitUntil(
            fn () => DB::table('information_schema.INNODB_TRX')->where('trx_state', 'LOCK WAIT')->count() === $count,
            "{$count} proses seharusnya menunggu kunci.",
        );
    }

    /**
     * @return array<int, int>
     */
    private function statuses(): array
    {
        $results = array_map(function (Process $worker): array {
            $worker->wait();

            return json_decode($worker->getOutput(), true) ?? $this->fail($worker->getOutput().$worker->getErrorOutput());
        }, $this->workers);

        $this->assertNotSame($results[0]['pid'], $results[1]['pid']);

        $statuses = array_column($results, 'status');
        sort($statuses);

        return $statuses;
    }

    private function project(User $owner): Project
    {
        return Project::query()->create([
            'code' => 'PRJ-'.Str::random(6), 'name' => 'Proyek Uji', 'pic_id' => $owner->id,
            'start_date' => '2026-12-01', 'status' => 'berjalan', 'created_by' => $owner->id,
        ]);
    }

    public function test_ac_stock_003_two_processes_allocating_four_of_five(): void
    {
        $users = [$this->userWithRole(RoleName::SuperAdmin), $this->userWithRole(RoleName::SuperAdmin)];
        $lot = app(StockService::class)->manualIn(null, 'Kaos', 'pcs', 5, 60000, $users[0]);
        $items = array_map(fn (User $user) => app(OrderService::class)->create($this->project($user), [
            'company_name' => 'PT Uji', 'pic_name' => 'PIC', 'phone' => '081234567890', 'shipping_address' => 'Jakarta',
            'items' => [['name' => 'Kaos', 'qty' => 4, 'unit_price' => '100000']],
        ], $user)->items->first(), $users);

        DB::beginTransaction();
        StockLot::query()->lockForUpdate()->findOrFail($lot->id);

        foreach ($users as $index => $user) {
            $this->startRequest($user, 'POST', route('stock-allocations.store'), [
                'order_item_id' => $items[$index]->id, 'stock_lot_id' => $lot->id, 'qty' => 4,
            ]);
        }

        $this->waitForBlockedWorkers(2);
        DB::commit();

        $this->assertSame([201, 422], $this->statuses());
        $this->assertEquals([5.0, 4.0], [$lot->fresh()->qty_on_hand, $lot->fresh()->qty_reserved]);
        $this->assertDatabaseCount('stock_allocations', 1);
        $this->artisan('stock:reconcile')->assertSuccessful();
    }

    public function test_ac_gen_003_two_processes_sending_the_same_form(): void
    {
        $owner = $this->userWithRole(RoleName::SuperAdmin);
        $sequence = ['prefix' => 'PRJ', 'period' => now('Asia/Jakarta')->format('ym')];
        DB::table('document_sequences')->insert($sequence + ['last_number' => 0]);

        DB::beginTransaction();
        DB::table('document_sequences')->where($sequence)->lockForUpdate()->first();

        $token = Str::uuid()->toString();
        $data = ['name' => 'Proyek Kembar', 'pic_id' => $owner->id, 'start_date' => '2026-12-01'];
        $this->startRequest($owner, 'POST', route('projects.store'), $data, $token);
        $this->startRequest($owner, 'POST', route('projects.store'), $data, $token);

        $running = fn () => count(array_filter($this->workers, fn (Process $worker) => $worker->isRunning()));
        $this->waitUntil(fn () => $running() === 1, 'Kiriman kedua seharusnya ditolak saat kiriman pertama masih diproses.');
        $this->waitForBlockedWorkers(1);
        DB::commit();

        $this->assertSame([201, 409], $this->statuses());
        $this->assertDatabaseCount('projects', 1);
    }

    public function test_ac_auth_005_two_processes_cannot_remove_both_super_admins(): void
    {
        $owners = [$this->userWithRole(RoleName::SuperAdmin), $this->userWithRole(RoleName::SuperAdmin)];

        DB::beginTransaction();
        User::query()->lockForUpdate()->get();

        $this->startRequest($owners[0], 'PATCH', route('users.status', $owners[1]), ['is_active' => false]);
        $this->startRequest($owners[1], 'PATCH', route('users.status', $owners[0]), ['is_active' => false]);

        $this->waitForBlockedWorkers(2);
        DB::commit();

        $this->assertSame([200, 422], $this->statuses());
        $this->assertSame(1, User::query()->where('is_active', true)->count());
    }

    public function test_ac_receipt_002_two_processes_receiving_the_same_remainder(): void
    {
        $owner = $this->userWithRole(RoleName::SuperAdmin);
        $project = $this->project($owner);
        $orderItem = app(OrderService::class)->create($project, [
            'company_name' => 'PT Uji', 'pic_name' => 'PIC', 'phone' => '081234567890', 'shipping_address' => 'Jakarta',
            'items' => [['name' => 'Kaos', 'qty' => 5, 'unit_price' => '100000']],
        ], $owner)->items->first();
        $item = app(PurchaseService::class)->create($project, [
            'expense_date' => '2026-12-01', 'amount' => '300000', 'description' => 'Nota',
            'items' => [['name' => 'Kaos', 'qty' => 5, 'unit_price' => '60000', 'order_item_id' => $orderItem->id]],
        ], $owner)->items->first();

        DB::beginTransaction();
        Project::query()->lockForUpdate()->findOrFail($project->id);
        Order::query()->lockForUpdate()->findOrFail($orderItem->order_id);

        foreach ([1, 2] as $ignored) {
            $this->startRequest($owner, 'POST', route('goods-receipts.store'), [
                'expense_item_id' => $item->id, 'qty' => 4, 'received_date' => '2026-12-01',
            ]);
        }

        $this->waitForBlockedWorkers(2);
        DB::commit();

        $this->assertSame([201, 422], $this->statuses());
        $this->assertEquals(4.0, $item->fresh()->receivedQty());
        $this->artisan('stock:reconcile', ['--identity' => true])->assertSuccessful();
    }

    public function test_customer_return_limit_holds_for_two_processes(): void
    {
        $owner = $this->userWithRole(RoleName::SuperAdmin);
        $project = $this->project($owner);
        $orders = app(OrderService::class);
        $order = $orders->create($project, [
            'company_name' => 'PT Uji', 'pic_name' => 'PIC', 'phone' => '081234567890', 'shipping_address' => 'Jakarta',
            'items' => [['name' => 'Jasa cetak', 'qty' => 5, 'unit_price' => '100000', 'tracks_stock' => false]],
        ], $owner);
        $item = $order->items->first();
        $orders->check($item, true, $owner);

        while ($order->status !== OrderStatus::SiapKirim) {
            $order = $orders->advance($order, $order->status->next(), null, $owner);
        }

        $orders->complete($order, $owner);

        DB::beginTransaction();
        Project::query()->lockForUpdate()->findOrFail($project->id);
        Order::query()->lockForUpdate()->findOrFail($order->id);

        foreach ([1, 2] as $ignored) {
            $this->startRequest($owner, 'POST', route('returns.store'), [
                'type' => 'pelanggan', 'order_item_id' => $item->id, 'qty' => 4, 'condition' => 'rusak',
                'resolution' => 'refund', 'reason' => 'Uji', 'return_date' => '2026-12-01',
            ]);
        }

        $this->waitForBlockedWorkers(2);
        DB::commit();

        $this->assertSame([201, 422], $this->statuses());
        $this->assertSame(4, (int) DB::table('returns')->sum('qty'));
    }
}
