<?php

namespace Tests\Feature;

use App\Economy\MarketService;
use App\Economy\NpcSupplyService;
use App\Economy\StarterPlotLease;
use App\Economy\StarterToolMaintenance;
use App\Economy\TerraGoldLedger;
use App\Economy\WheatProductionService;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class MySqlMarketConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (! $this->usesIsolatedMySql()) {
            $this->markTestSkipped('Requires the isolated terraverse_codex_test MySQL database.');
        }
        Artisan::call('migrate:fresh', ['--force' => true]);
    }

    protected function tearDown(): void
    {
        try {
            if (app()->bound('config') && $this->usesIsolatedMySql()) {
                Artisan::call('migrate:fresh', ['--force' => true]);
            }
        } finally {
            parent::tearDown();
        }
    }

    private function usesIsolatedMySql(): bool
    {
        if (config('database.default') !== 'mysql') {
            return false;
        }
        $connection = config('database.connections.mysql');
        if ($connection['database'] !== 'terraverse_codex_test'
            || ! in_array($connection['host'], ['127.0.0.1', 'localhost'], true)
            || ! empty($connection['url']) || ! empty($connection['unix_socket'])) {
            return false;
        }

        return DB::connection('mysql')->selectOne('SELECT DATABASE() AS name')->name === 'terraverse_codex_test';
    }

    public function test_two_buyers_competing_for_one_reserved_unit_settle_once(): void
    {
        [$seller, $firstBuyer, $secondBuyer] = $this->playersWithOneWheat();
        $sell = app(MarketService::class)->place($seller, 'sell', 'wheat', 10, 1, 'concurrent-sell-'.bin2hex(random_bytes(4)));
        $orders = $this->runConcurrentBuys([
            [$firstBuyer, 'compete-'.bin2hex(random_bytes(4)), 10, 1],
            [$secondBuyer, 'compete-'.bin2hex(random_bytes(4)), 10, 1],
        ]);

        $this->assertCount(2, $orders);
        $this->assertCount(1, array_filter($orders, fn (array $order): bool => $order['status'] === 'filled'));
        $this->assertCount(1, array_filter($orders, fn (array $order): bool => $order['status'] === 'open'));
        $this->assertSame(1, DB::table('market_fills')->where('sell_order_id', $sell->id)->count());
        $this->assertDatabaseHas('player_inventory', [
            'owner_user_id' => $seller->id, 'quantity' => 0, 'reserved_quantity' => 0,
        ]);
        $buyerStock = DB::table('player_inventory')->whereIn('owner_user_id', [$firstBuyer->id, $secondBuyer->id])->sum('quantity');
        $this->assertSame(1, (int) $buyerStock);
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_concurrent_replay_uses_one_order_and_one_tg_reservation(): void
    {
        $buyer = User::factory()->create();
        app(TerraGoldLedger::class)->issueStarter($buyer);
        $key = 'same-key-'.bin2hex(random_bytes(4));
        $orders = $this->runConcurrentBuys([
            [$buyer, $key, 20, 2],
            [$buyer, $key, 20, 2],
        ]);

        $this->assertSame($orders[0]['id'], $orders[1]['id']);
        $this->assertSame(1, DB::table('market_orders')->where('owner_user_id', $buyer->id)
            ->where('request_key', $key)->count());
        $this->assertSame(99_960, app(TerraGoldLedger::class)->starterBalance($buyer));
        $this->assertSame(40, app(TerraGoldLedger::class)->reservedStarterBalance($buyer));
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_concurrent_buy_orders_cannot_reserve_the_same_storage_twice(): void
    {
        $buyer = User::factory()->create();
        app(TerraGoldLedger::class)->issueStarter($buyer);
        DB::table('player_inventory')->insert([
            'owner_user_id' => $buyer->id,
            'product_id' => DB::table('market_products')->where('code', 'wheat')->value('id'),
            'quantity' => 999_997,
            'reserved_quantity' => 0,
            'buy_reserved_quantity' => 0,
        ]);

        $orders = $this->runConcurrentBuys([
            [$buyer, 'capacity-first-'.bin2hex(random_bytes(4)), 10, 3],
            [$buyer, 'capacity-second-'.bin2hex(random_bytes(4)), 10, 3],
        ], 'market-buy-capacity');

        $this->assertCount(1, array_filter($orders, fn (array $order): bool => $order['status'] === 'open'));
        $this->assertCount(1, array_filter($orders, fn (array $order): bool => $order['status'] === 'capacity-rejected'));
        $this->assertDatabaseHas('player_inventory', [
            'owner_user_id' => $buyer->id, 'quantity' => 999_997, 'buy_reserved_quantity' => 3,
        ]);
        $this->assertSame(1, DB::table('market_orders')->where('owner_user_id', $buyer->id)->count());
        $this->assertSame(99_970, app(TerraGoldLedger::class)->starterBalance($buyer));
        $this->assertSame(30, app(TerraGoldLedger::class)->reservedStarterBalance($buyer));
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_concurrent_buy_orders_obey_one_remaining_hourly_slot(): void
    {
        $buyer = User::factory()->create();
        app(TerraGoldLedger::class)->issueStarter($buyer);
        $productId = DB::table('market_products')->where('code', 'wheat')->value('id');
        $now = now();
        $olderOrders = [];
        for ($index = 0; $index < 99; $index++) {
            $olderOrders[] = [
                'owner_user_id' => $buyer->id, 'product_id' => $productId,
                'side' => 'buy', 'unit_price_tg' => 10, 'quantity' => 1,
                'remaining_quantity' => 1, 'status' => 'cancelled',
                'request_key' => 'older-buy-'.$index,
                'created_at' => $now, 'updated_at' => $now,
            ];
        }
        DB::table('market_orders')->insert($olderOrders);

        $orders = $this->runConcurrentBuys([
            [$buyer, 'hourly-first-'.bin2hex(random_bytes(4)), 10, 1],
            [$buyer, 'hourly-second-'.bin2hex(random_bytes(4)), 10, 1],
        ], 'market-buy-velocity');

        $this->assertCount(1, array_filter($orders, fn (array $order): bool => $order['status'] === 'open'));
        $this->assertCount(1, array_filter($orders, fn (array $order): bool => $order['status'] === 'velocity-rejected'));
        $this->assertSame(100, DB::table('market_orders')->where('owner_user_id', $buyer->id)->count());
        $this->assertDatabaseHas('player_inventory', [
            'owner_user_id' => $buyer->id, 'quantity' => 0, 'buy_reserved_quantity' => 1,
        ]);
        $this->assertSame(99_990, app(TerraGoldLedger::class)->starterBalance($buyer));
        $this->assertSame(10, app(TerraGoldLedger::class)->reservedStarterBalance($buyer));
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_cancellation_racing_with_fill_has_one_settled_outcome(): void
    {
        [$seller, $buyer] = $this->playersWithOneWheat();
        $market = app(MarketService::class);
        $buy = $market->place($buyer, 'buy', 'wheat', 10, 1, 'race-buy-'.bin2hex(random_bytes(4)));
        $this->assertSame('open', $buy->status);

        [$cancellation, $sell] = $this->runConcurrentBuys([
            [$buyer, 'race-cancel', (int) $buy->id, 0, 'market-cancel'],
            [$seller, 'race-sell-'.bin2hex(random_bytes(4)), 10, 1, 'market-sell'],
        ]);

        $restingBuy = DB::table('market_orders')->where('id', $buy->id)->first();
        $this->assertSame($restingBuy->status === 'cancelled', $cancellation['status'] === 'cancelled');
        if ($restingBuy->status === 'cancelled') {
            $this->assertSame('open', $sell['status']);
            $this->assertDatabaseCount('market_fills', 0);
            $this->assertSame(100_000, app(TerraGoldLedger::class)->starterBalance($buyer));
            $this->assertSame(0, app(TerraGoldLedger::class)->reservedStarterBalance($buyer));
            $this->assertDatabaseHas('player_inventory', [
                'owner_user_id' => $seller->id, 'quantity' => 1, 'reserved_quantity' => 1,
            ]);
        } else {
            $this->assertSame('filled', $restingBuy->status);
            $this->assertSame('filled', $sell['status']);
            $this->assertDatabaseCount('market_fills', 1);
            $this->assertSame(99_990, app(TerraGoldLedger::class)->starterBalance($buyer));
            $this->assertSame(0, app(TerraGoldLedger::class)->reservedStarterBalance($buyer));
            $this->assertDatabaseHas('player_inventory', [
                'owner_user_id' => $buyer->id, 'quantity' => 1, 'reserved_quantity' => 0,
            ]);
        }
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_concurrent_npc_purchase_replay_moves_stock_and_tg_once(): void
    {
        $buyer = User::factory()->create();
        app(TerraGoldLedger::class)->issueStarter($buyer);
        $beforeStock = (int) DB::table('npc_supplies')->value('available_quantity');
        $key = 'npc-replay-'.bin2hex(random_bytes(4));
        $purchases = $this->runConcurrentBuys([
            [$buyer, $key, 0, 1],
            [$buyer, $key, 0, 1],
        ], 'npc-purchase');

        $this->assertSame($purchases[0]['id'], $purchases[1]['id']);
        $this->assertSame(1, DB::table('npc_supply_purchases')->where('buyer_user_id', $buyer->id)
            ->where('request_key', $key)->count());
        $this->assertSame($beforeStock - 1, (int) DB::table('npc_supplies')->value('available_quantity'));
        $this->assertDatabaseHas('player_inventory', ['owner_user_id' => $buyer->id, 'quantity' => 1]);
        $this->assertSame(99_990, app(TerraGoldLedger::class)->starterBalance($buyer));
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_due_production_job_completes_once_after_new_processes_boot(): void
    {
        $farmer = User::factory()->create();
        app(TerraGoldLedger::class)->issueStarter($farmer);
        $production = app(WheatProductionService::class);
        $production->grantStarterWorkers($farmer);
        app(StarterPlotLease::class)->grant($farmer);
        $workerId = DB::table('production_workers')->where('owner_user_id', $farmer->id)->value('id');
        $job = $production->start($farmer, (int) $workerId, 'recovery-job-'.bin2hex(random_bytes(4)));
        DB::table('production_jobs')->where('id', $job->id)->update(['ready_at' => now()->subMinute()]);

        $completions = $this->runConcurrentBuys([
            [$farmer, 'complete-one', (int) $job->id, 0],
            [$farmer, 'complete-two', (int) $job->id, 0],
        ], 'production-complete');

        $this->assertSame($completions[0]['id'], $completions[1]['id']);
        $this->assertSame('completed', $completions[0]['status']);
        $this->assertDatabaseHas('player_inventory', ['owner_user_id' => $farmer->id, 'quantity' => 100]);
        $this->assertDatabaseHas('production_workers', ['id' => $workerId, 'state' => 'idle']);
        $this->assertDatabaseHas('tg_accounts', ['account_key' => 'system:wheat-production:starter', 'balance_tg' => 40]);
        $this->assertDatabaseHas('tg_accounts', ['account_key' => 'system:wheat-tool-upkeep:starter', 'balance_tg' => 2]);
        $this->assertDatabaseHas('tg_accounts', ['account_key' => 'system:wheat-labor:starter', 'balance_tg' => 0]);
        $this->assertDatabaseHas('tg_accounts', ['account_key' => 'system:worker-wages:starter', 'balance_tg' => 3]);
        $this->assertDatabaseHas('production_workers', ['id' => $workerId, 'wages_earned_tg' => 3]);
        $this->assertSame(1, DB::table('tg_transactions')->where('reason', 'worker-wage')->count());
        $this->assertDatabaseHas('tg_accounts', ['account_key' => 'system:npc-wheat-seed:starter', 'balance_tg' => 5]);
        $this->assertDatabaseCount('production_jobs', 1);
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_two_workers_competing_for_the_last_seed_start_only_one_job(): void
    {
        $farmer = User::factory()->create();
        app(TerraGoldLedger::class)->issueStarter($farmer);
        $production = app(WheatProductionService::class);
        $production->grantStarterWorkers($farmer);
        app(StarterPlotLease::class)->grant($farmer);
        $workers = DB::table('production_workers')->where('owner_user_id', $farmer->id)
            ->orderBy('starter_slot')->pluck('id');
        $seedProductId = DB::table('market_products')->where('code', 'wheat-seed')->value('id');
        DB::table('npc_supplies')->where('product_id', $seedProductId)
            ->update(['available_quantity' => 1]);

        $starts = $this->runConcurrentBuys([
            [$farmer, 'last-seed-one', (int) $workers[0], 0],
            [$farmer, 'last-seed-two', (int) $workers[1], 0],
        ], 'production-start-seed');

        $this->assertSame(['seed-exhausted', 'started'], collect($starts)->pluck('status')->sort()->values()->all());
        $this->assertDatabaseCount('production_jobs', 1);
        $this->assertDatabaseHas('npc_supplies', ['product_id' => $seedProductId, 'available_quantity' => 0]);
        $this->assertSame(99_950, app(TerraGoldLedger::class)->starterBalance($farmer));
        $this->assertDatabaseHas('tg_accounts', ['account_key' => 'system:npc-wheat-seed:starter', 'balance_tg' => 5]);
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_concurrent_starts_post_tool_and_labor_expenses_once_per_job(): void
    {
        $farmer = User::factory()->create();
        app(TerraGoldLedger::class)->issueStarter($farmer);
        $production = app(WheatProductionService::class);
        $production->grantStarterWorkers($farmer);
        app(StarterPlotLease::class)->grant($farmer);
        $workers = DB::table('production_workers')->where('owner_user_id', $farmer->id)
            ->orderBy('starter_slot')->pluck('id');

        $starts = $this->runConcurrentBuys([
            [$farmer, 'expense-race-job-1', (int) $workers[0], 0],
            [$farmer, 'expense-race-job-2', (int) $workers[1], 0],
        ], 'production-start-seed');

        $this->assertSame(['started', 'started'], collect($starts)->pluck('status')->all());
        $this->assertDatabaseCount('production_jobs', 2);
        $this->assertSame(2, DB::table('production_jobs')->where('expense_rules_version', 'wheat-expense-1')
            ->where('tool_upkeep_cost_tg', 2)->where('labor_cost_tg', 3)->count());
        $this->assertSame([1, 1], DB::table('player_equipment')->where('owner_user_id', $farmer->id)
            ->orderBy('starter_slot')->pluck('use_count')->map(fn ($uses): int => (int) $uses)->all());
        $this->assertSame(99_900, app(TerraGoldLedger::class)->starterBalance($farmer));
        $this->assertDatabaseHas('tg_accounts', ['account_key' => 'system:wheat-production:starter', 'balance_tg' => 80]);
        $this->assertDatabaseHas('tg_accounts', ['account_key' => 'system:wheat-tool-upkeep:starter', 'balance_tg' => 4]);
        $this->assertDatabaseHas('tg_accounts', ['account_key' => 'system:wheat-labor:starter', 'balance_tg' => 6]);
        $this->assertDatabaseHas('tg_accounts', ['account_key' => 'system:npc-wheat-seed:starter', 'balance_tg' => 10]);
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_concurrent_duplicate_tool_repair_spends_prepaid_upkeep_once(): void
    {
        $farmer = User::factory()->create();
        app(TerraGoldLedger::class)->issueStarter($farmer);
        $production = app(WheatProductionService::class);
        $production->grantStarterWorkers($farmer);
        app(StarterPlotLease::class)->grant($farmer);
        $workerId = (int) DB::table('production_workers')->where('owner_user_id', $farmer->id)
            ->where('starter_slot', 1)->value('id');
        $job = $production->start($farmer, $workerId, 'repair-race-job-1');
        DB::table('production_jobs')->where('id', $job->id)->update(['ready_at' => now()->subMinute()]);
        $production->complete($farmer, (int) $job->id);

        $repairs = $this->runConcurrentBuys([
            [$farmer, 'repair-race-key-1', (int) $job->equipment_id, 0],
            [$farmer, 'repair-race-key-1', (int) $job->equipment_id, 0],
        ], 'tool-repair');

        $this->assertSame($repairs[0]['id'], $repairs[1]['id']);
        $this->assertDatabaseCount('equipment_repairs', 1);
        $this->assertDatabaseHas('player_equipment', [
            'id' => $job->equipment_id, 'wear_uses' => 0, 'upkeep_fund_tg' => 0, 'use_count' => 1,
        ]);
        $this->assertDatabaseHas('tg_accounts', ['account_key' => 'system:wheat-tool-upkeep:starter', 'balance_tg' => 0]);
        $this->assertDatabaseHas('tg_accounts', ['account_key' => 'system:wheat-tool-repair:starter', 'balance_tg' => 2]);
        $this->assertSame(99_950, app(TerraGoldLedger::class)->starterBalance($farmer));
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_concurrent_starts_auto_repair_each_worn_hoe_once(): void
    {
        config(['game.starter_tool_durability_uses' => 20]);
        $farmer = User::factory()->create();
        app(TerraGoldLedger::class)->issueStarter($farmer);
        $production = app(WheatProductionService::class);
        $production->grantStarterWorkers($farmer);
        app(StarterPlotLease::class)->grant($farmer);
        app(StarterToolMaintenance::class)->setAutoRepair($farmer, true);
        $workers = DB::table('production_workers')->where('owner_user_id', $farmer->id)
            ->orderBy('starter_slot')->pluck('id')->map(fn ($id): int => (int) $id)->all();
        foreach ($workers as $workerId) {
            $job = $production->start($farmer, $workerId, 'auto-race-setup-'.$workerId);
            DB::table('production_jobs')->where('id', $job->id)->update(['ready_at' => now()->subMinute()]);
            $production->complete($farmer, (int) $job->id);
        }
        DB::table('player_equipment')->where('owner_user_id', $farmer->id)->update(['wear_uses' => 20]);

        $starts = $this->runConcurrentBuys([
            [$farmer, 'auto-race-key-1', $workers[0], 0],
            [$farmer, 'auto-race-key-2', $workers[0], 0],
            [$farmer, 'auto-race-key-3', $workers[1], 0],
        ], 'production-start');

        $statuses = array_column($starts, 'status');
        sort($statuses);
        $this->assertSame(['busy', 'started', 'started'], $statuses);
        $this->assertDatabaseCount('equipment_repairs', 2);
        $this->assertSame(2, DB::table('equipment_repairs')->distinct()->count('equipment_id'));
        $this->assertSame(2, DB::table('player_equipment')->where('owner_user_id', $farmer->id)
            ->where('wear_uses', 1)->where('upkeep_fund_tg', 2)->count());
        $this->assertDatabaseHas('tg_accounts', ['account_key' => 'system:wheat-tool-upkeep:starter', 'balance_tg' => 4]);
        $this->assertDatabaseHas('tg_accounts', ['account_key' => 'system:wheat-tool-repair:starter', 'balance_tg' => 4]);
        $this->assertSame(99_800, app(TerraGoldLedger::class)->starterBalance($farmer));
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_concurrent_duplicate_seed_restock_moves_finite_stock_once(): void
    {
        $operator = User::factory()->create();
        $requestKey = 'seed-race-'.bin2hex(random_bytes(4));

        $events = $this->runConcurrentBuys([
            [$operator, $requestKey, 0, 500],
            [$operator, $requestKey, 0, 500],
        ], 'seed-restock');

        $this->assertSame($events[0]['id'], $events[1]['id']);
        $this->assertDatabaseCount('seed_restock_events', 1);
        $this->assertDatabaseHas('seed_stock_reserves', ['remaining_quantity' => 999_500]);
        $seedProductId = DB::table('market_products')->where('code', 'wheat-seed')->value('id');
        $this->assertDatabaseHas('npc_supplies', [
            'product_id' => $seedProductId, 'available_quantity' => 100_500,
        ]);
    }

    public function test_two_workers_cannot_consume_the_same_owned_seed(): void
    {
        $farmer = User::factory()->create();
        app(TerraGoldLedger::class)->issueStarter($farmer);
        $production = app(WheatProductionService::class);
        $production->grantStarterWorkers($farmer);
        app(StarterPlotLease::class)->grant($farmer);
        app(NpcSupplyService::class)->purchaseWheatSeeds($farmer, 1, 'race-owned-buy-1');
        $seedProductId = DB::table('market_products')->where('code', 'wheat-seed')->value('id');
        DB::table('npc_supplies')->where('product_id', $seedProductId)
            ->update(['available_quantity' => 0]);
        $workers = DB::table('production_workers')->where('owner_user_id', $farmer->id)
            ->orderBy('starter_slot')->pluck('id');

        $starts = $this->runConcurrentBuys([
            [$farmer, 'race-owned-job-1', (int) $workers[0], 0],
            [$farmer, 'race-owned-job-2', (int) $workers[1], 0],
        ], 'production-start-seed');

        $this->assertSame(['seed-exhausted', 'started'], collect($starts)->pluck('status')->sort()->values()->all());
        $this->assertDatabaseCount('production_jobs', 1);
        $this->assertDatabaseHas('production_jobs', ['input_source' => 'owned', 'cost_tg' => 45]);
        $this->assertDatabaseHas('player_inventory', [
            'owner_user_id' => $farmer->id, 'product_id' => $seedProductId, 'quantity' => 0,
        ]);
        $this->assertSame(99_950, app(TerraGoldLedger::class)->starterBalance($farmer));
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_concurrent_duplicate_lease_renewal_charges_virtual_tg_once(): void
    {
        $farmer = User::factory()->create();
        app(TerraGoldLedger::class)->issueStarter($farmer);
        app(StarterPlotLease::class)->grant($farmer);
        $key = 'rent-race-'.bin2hex(random_bytes(4));

        $renewals = $this->runConcurrentBuys([
            [$farmer, $key, 0, 0],
            [$farmer, $key, 0, 0],
        ], 'lease-renew');

        $this->assertSame($renewals[0]['id'], $renewals[1]['id']);
        $this->assertDatabaseCount('plot_lease_renewals', 1);
        $this->assertSame(99_900, app(TerraGoldLedger::class)->starterBalance($farmer));
        $this->assertDatabaseHas('tg_accounts', [
            'account_key' => 'system:land-rent:starter', 'balance_tg' => 100,
        ]);
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_capacity_migration_backfills_existing_open_buy_orders(): void
    {
        Artisan::call('migrate:rollback', ['--step' => 26, '--force' => true]);
        $this->assertFalse(Schema::hasColumn('player_inventory', 'buy_reserved_quantity'));

        $buyer = User::factory()->create();
        $buyerWithoutStock = User::factory()->create();
        $productId = DB::table('market_products')->where('code', 'wheat')->value('id');
        DB::table('player_inventory')->insert([
            'owner_user_id' => $buyer->id, 'product_id' => $productId,
            'quantity' => 2, 'reserved_quantity' => 0,
        ]);
        foreach ([$buyer, $buyerWithoutStock] as $user) {
            DB::table('market_orders')->insert([
                'owner_user_id' => $user->id, 'product_id' => $productId,
                'side' => 'buy', 'unit_price_tg' => 10, 'quantity' => 3,
                'remaining_quantity' => 3, 'status' => 'open',
                'request_key' => 'legacy-buy-'.$user->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        Artisan::call('migrate', ['--force' => true]);
        $this->assertDatabaseHas('player_inventory', [
            'owner_user_id' => $buyer->id, 'quantity' => 2, 'buy_reserved_quantity' => 3,
        ]);
        $this->assertDatabaseHas('player_inventory', [
            'owner_user_id' => $buyerWithoutStock->id, 'quantity' => 0, 'buy_reserved_quantity' => 3,
        ]);
    }

    /** @return array{User, User, User} */
    private function playersWithOneWheat(): array
    {
        $seller = User::factory()->create();
        $firstBuyer = User::factory()->create();
        $secondBuyer = User::factory()->create();
        $ledger = app(TerraGoldLedger::class);
        foreach ([$seller, $firstBuyer, $secondBuyer] as $user) {
            $ledger->issueStarter($user);
        }
        DB::table('player_inventory')->insert([
            'owner_user_id' => $seller->id,
            'product_id' => DB::table('market_products')->where('code', 'wheat')->value('id'),
            'quantity' => 1,
            'reserved_quantity' => 0,
        ]);

        return [$seller, $firstBuyer, $secondBuyer];
    }

    /** @param list<array{User, string, int, int, string?}> $requests
     * @return list<array{id: int, status: string}>
     */
    private function runConcurrentBuys(array $requests, string $operation = 'market-buy'): array
    {
        $base = sys_get_temp_dir().DIRECTORY_SEPARATOR.'terraverse-market-'.bin2hex(random_bytes(8));
        $gate = $base.'-go';
        $readyPaths = array_map(fn (int $index): string => $base.'-ready-'.$index, array_keys($requests));
        $processes = [];

        try {
            foreach ($requests as $index => [$user, $key, $price, $quantity]) {
                $process = new Process([
                    PHP_BINARY, base_path('tests/Support/MarketWorker.php'),
                    (string) $user->id, $key, (string) $price, (string) $quantity,
                    $gate, $readyPaths[$index], $requests[$index][4] ?? $operation,
                ], base_path());
                $process->setTimeout(90);
                $process->start();
                $processes[] = $process;
            }

            $deadline = microtime(true) + 45;
            while (count(array_filter($readyPaths, 'file_exists')) < count($readyPaths) && microtime(true) < $deadline) {
                usleep(10_000);
            }
            foreach ($readyPaths as $readyPath) {
                $this->assertFileExists($readyPath);
            }
            file_put_contents($gate, 'go');

            $orders = [];
            foreach ($processes as $process) {
                $process->wait();
                $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
                $orders[] = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            }

            return $orders;
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }
            foreach ([$gate, ...$readyPaths] as $path) {
                if (file_exists($path)) {
                    unlink($path);
                }
            }
        }
    }
}
