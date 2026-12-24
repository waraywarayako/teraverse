<?php

namespace Tests\Feature;

use App\Economy\MarketService;
use App\Economy\TerraGoldLedger;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WheatProductionApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_worker_completes_server_timed_wheat_job_once(): void
    {
        $this->travelTo(Carbon::parse('2026-12-20 10:00:00 UTC'));
        $this->getJson('/api/production/state')->assertUnauthorized();
        $token = $this->register('farmer@example.com');
        Auth::forgetGuards();
        $state = $this->withToken($token)->getJson('/api/production/state')->assertOk()
            ->assertJsonPath('recipe.recipeKey', 'grow-wheat')
            ->assertJsonPath('recipe.costTG', 50)
            ->assertJsonPath('recipe.outputQuantity', 100)
            ->assertJsonPath('recipe.durationMinutes', 10)
            ->assertJsonPath('recipe.inputProduct', 'wheat-seed')
            ->assertJsonPath('recipe.inputQuantity', 1)
            ->assertJsonPath('recipe.inputCostTG', 5)
            ->assertJsonPath('wheatSeedSupply.availableQuantity', 100_000)
            ->assertJsonPath('wheatInventory.quantity', 0)
            ->assertJsonPath('wheatInventory.capacity', 1_000_000);
        $this->assertCount(2, $state->json('workers'));
        $this->assertCount(2, $state->json('equipment'));
        $this->assertSame('hand-hoe', $state->json('equipment.0.code'));
        $this->assertSame('usable', $state->json('equipment.0.state'));
        $this->assertSame('idle', $state->json('workers.0.state'));
        $workerId = $state->json('workers.0.id');

        Auth::forgetGuards();
        $started = $this->withToken($token)->postJson('/api/production/jobs', [
            'workerId' => $workerId, 'requestKey' => 'grow-wheat-001',
        ])->assertOk()->assertJsonPath('job.status', 'pending')
            ->assertJsonPath('job.outputQuantity', 100)
            ->assertJsonPath('job.costTG', 50);
        $jobId = $started->json('job.id');
        $this->assertSame($state->json('equipment.0.id'), $started->json('job.equipmentId'));
        $this->assertSame('2026-12-20 10:10:00', $started->json('job.readyAt'));
        $farmer = User::where('email', 'farmer@example.com')->firstOrFail();
        $this->assertSame(99_950, app(TerraGoldLedger::class)->starterBalance($farmer));
        $this->assertDatabaseHas('tg_accounts', ['account_key' => 'system:wheat-production:starter', 'balance_tg' => 40]);
        $this->assertDatabaseHas('tg_accounts', ['account_key' => 'system:wheat-tool-upkeep:starter', 'balance_tg' => 2]);
        $this->assertDatabaseHas('tg_accounts', ['account_key' => 'system:wheat-labor:starter', 'balance_tg' => 3]);
        $this->assertDatabaseHas('tg_accounts', ['account_key' => 'system:npc-wheat-seed:starter', 'balance_tg' => 5]);
        $seedProductId = DB::table('market_products')->where('code', 'wheat-seed')->value('id');
        $this->assertDatabaseHas('production_jobs', [
            'id' => $jobId, 'input_product_id' => $seedProductId,
            'input_quantity' => 1, 'input_cost_tg' => 5,
        ]);
        $this->assertDatabaseHas('npc_supplies', ['product_id' => $seedProductId, 'available_quantity' => 99_999]);
        $this->assertDatabaseHas('production_workers', ['id' => $workerId, 'state' => 'busy']);

        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/production/jobs', [
            'workerId' => $workerId, 'requestKey' => 'second-job-001',
        ])->assertStatus(409);
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/production/jobs/'.$jobId.'/complete')->assertStatus(409);
        $this->travel(10)->minutes();
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/production/jobs/'.$jobId.'/complete')->assertOk()
            ->assertJsonPath('job.status', 'completed');
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/production/jobs/'.$jobId.'/complete')->assertOk()
            ->assertJsonPath('job.status', 'completed');
        $this->assertDatabaseHas('player_inventory', ['owner_user_id' => $farmer->id, 'quantity' => 100]);
        $this->assertDatabaseHas('production_workers', ['id' => $workerId, 'state' => 'idle']);
        $this->assertDatabaseCount('production_jobs', 1);
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_each_worker_requires_its_own_usable_starter_tool_and_existing_job_can_finish(): void
    {
        $token = $this->register('equipped-farmer@example.com');
        $farmer = User::where('email', 'equipped-farmer@example.com')->firstOrFail();
        $workers = DB::table('production_workers')->where('owner_user_id', $farmer->id)
            ->orderBy('starter_slot')->pluck('id');
        $tools = DB::table('player_equipment')->where('owner_user_id', $farmer->id)
            ->orderBy('starter_slot')->pluck('id');
        $this->assertCount(2, $tools);

        DB::table('player_equipment')->where('id', $tools[1])->update(['state' => 'unusable']);
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/production/jobs', [
            'workerId' => $workers[1], 'requestKey' => 'no-usable-tool-001',
        ])->assertStatus(409)->assertJsonPath('message', 'A usable starter hand hoe is required for this worker.');
        $this->assertDatabaseCount('production_jobs', 0);
        $this->assertDatabaseHas('production_workers', ['id' => $workers[1], 'state' => 'idle']);
        $this->assertSame(100_000, app(TerraGoldLedger::class)->starterBalance($farmer));

        Auth::forgetGuards();
        $first = $this->withToken($token)->postJson('/api/production/jobs', [
            'workerId' => $workers[0], 'requestKey' => 'equipped-job-001',
        ])->assertOk()->assertJsonPath('job.equipmentId', $tools[0]);
        DB::table('player_equipment')->where('id', $tools[1])->update(['state' => 'usable']);
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/production/jobs', [
            'workerId' => $workers[1], 'requestKey' => 'equipped-job-002',
        ])->assertOk()->assertJsonPath('job.equipmentId', $tools[1]);
        $this->assertSame(99_900, app(TerraGoldLedger::class)->starterBalance($farmer));
        $seedProductId = DB::table('market_products')->where('code', 'wheat-seed')->value('id');
        $this->assertDatabaseHas('npc_supplies', ['product_id' => $seedProductId, 'available_quantity' => 99_998]);

        DB::table('player_equipment')->where('id', $tools[0])->update(['state' => 'unusable']);
        $this->travel(10)->minutes();
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/production/jobs/'.$first->json('job.id').'/complete')
            ->assertOk()->assertJsonPath('job.equipmentId', $tools[0]);
        $this->assertDatabaseHas('player_inventory', ['owner_user_id' => $farmer->id, 'quantity' => 100]);
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_exhausted_seed_stock_rejects_a_job_without_spending_tg(): void
    {
        $token = $this->register('seed-stock-farmer@example.com');
        $farmer = User::where('email', 'seed-stock-farmer@example.com')->firstOrFail();
        $workerId = DB::table('production_workers')->where('owner_user_id', $farmer->id)->value('id');
        $seedProductId = DB::table('market_products')->where('code', 'wheat-seed')->value('id');
        DB::table('npc_supplies')->where('product_id', $seedProductId)->update(['available_quantity' => 0]);

        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/production/jobs', [
            'workerId' => $workerId, 'requestKey' => 'no-seed-stock-001',
        ])->assertStatus(409)->assertJsonPath('message', 'NPC wheat seed stock is exhausted.');
        $this->assertDatabaseCount('production_jobs', 0);
        $this->assertDatabaseHas('production_workers', ['id' => $workerId, 'state' => 'idle']);
        $this->assertSame(100_000, app(TerraGoldLedger::class)->starterBalance($farmer));

        DB::table('npc_supplies')->where('product_id', $seedProductId)->update(['available_quantity' => 1]);
        Auth::forgetGuards();
        $started = $this->withToken($token)->postJson('/api/production/jobs', [
            'workerId' => $workerId, 'requestKey' => 'seed-stock-job-001',
        ])->assertOk()->assertJsonPath('job.inputQuantity', 1)->assertJsonPath('job.inputCostTG', 5);
        $this->assertDatabaseHas('npc_supplies', ['product_id' => $seedProductId, 'available_quantity' => 0]);
        $this->assertSame(99_950, app(TerraGoldLedger::class)->starterBalance($farmer));
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/production/jobs', [
            'workerId' => $workerId, 'requestKey' => 'seed-stock-job-001',
        ])->assertOk()->assertJsonPath('job.id', $started->json('job.id'));
        $this->assertDatabaseHas('npc_supplies', ['product_id' => $seedProductId, 'available_quantity' => 0]);
        $this->assertSame(99_950, app(TerraGoldLedger::class)->starterBalance($farmer));
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_replay_validation_and_cross_player_access(): void
    {
        $firstToken = $this->register('first@example.com');
        $secondToken = $this->register('second@example.com');
        $first = User::where('email', 'first@example.com')->firstOrFail();
        $workerId = DB::table('production_workers')->where('owner_user_id', $first->id)->orderBy('id')->value('id');

        Auth::forgetGuards();
        $this->withToken($secondToken)->postJson('/api/production/jobs', [
            'workerId' => $workerId, 'requestKey' => 'foreign-worker',
        ])->assertNotFound();
        Auth::forgetGuards();
        $this->withToken($firstToken)->postJson('/api/production/jobs', [
            'workerId' => $workerId, 'requestKey' => 'valid-job-001', 'outputQuantity' => 999999,
        ])->assertUnprocessable();
        Auth::forgetGuards();
        $firstJob = $this->withToken($firstToken)->postJson('/api/production/jobs', [
            'workerId' => $workerId, 'requestKey' => 'valid-job-001',
        ])->assertOk();
        $jobId = $firstJob->json('job.id');
        Auth::forgetGuards();
        $this->withToken($firstToken)->postJson('/api/production/jobs', [
            'workerId' => $workerId, 'requestKey' => 'valid-job-001',
        ])->assertOk()->assertJsonPath('job.id', $jobId);
        $secondWorkerId = DB::table('production_workers')->where('owner_user_id', $first->id)->orderByDesc('id')->value('id');
        Auth::forgetGuards();
        $this->withToken($firstToken)->postJson('/api/production/jobs', [
            'workerId' => $secondWorkerId, 'requestKey' => 'valid-job-001',
        ])->assertStatus(409);
        Auth::forgetGuards();
        $this->withToken($secondToken)->postJson('/api/production/jobs/'.$jobId.'/complete')->assertNotFound();
        $this->assertDatabaseCount('production_jobs', 1);
        $this->assertSame(99_950, app(TerraGoldLedger::class)->starterBalance($first));
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_new_wheat_jobs_require_active_owned_farmland_and_record_the_plot(): void
    {
        $token = $this->register('plot-gated-farmer@example.com');
        $farmer = User::where('email', 'plot-gated-farmer@example.com')->firstOrFail();
        $plotId = DB::table('plot_leases')->where('owner_user_id', $farmer->id)->value('plot_id');
        $workers = DB::table('production_workers')->where('owner_user_id', $farmer->id)
            ->orderBy('starter_slot')->pluck('id');
        DB::table('plot_leases')->where('plot_id', $plotId)
            ->update(['free_rent_until' => now('UTC')->subDay(),
                'rent_paid_until' => now('UTC')->subDay()]);

        Auth::forgetGuards();
        $first = $this->withToken($token)->postJson('/api/production/jobs', [
            'workerId' => $workers[0], 'requestKey' => 'plot-job-first',
        ])->assertOk()->assertJsonPath('job.plotId', $plotId);
        $jobId = $first->json('job.id');
        $this->assertDatabaseHas('production_jobs', ['id' => $jobId, 'plot_id' => $plotId]);
        $this->assertSame(99_950, app(TerraGoldLedger::class)->starterBalance($farmer));

        DB::table('plot_leases')->where('plot_id', $plotId)->update(['status' => 'suspended']);
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/production/jobs', [
            'workerId' => $workers[1], 'requestKey' => 'plot-job-second',
        ])->assertStatus(409)->assertJsonPath('message', 'An active owned farmland lease is required.');
        $this->assertDatabaseCount('production_jobs', 1);
        $this->assertDatabaseHas('production_workers', ['id' => $workers[1], 'state' => 'idle']);
        $this->assertSame(99_950, app(TerraGoldLedger::class)->starterBalance($farmer));

        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/production/jobs', [
            'workerId' => $workers[0], 'requestKey' => 'plot-job-first',
        ])->assertOk()->assertJsonPath('job.id', $jobId);
        $this->travel(10)->minutes();
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/production/jobs/'.$jobId.'/complete')->assertOk()
            ->assertJsonPath('job.plotId', $plotId);
        $this->assertDatabaseHas('player_inventory', ['owner_user_id' => $farmer->id, 'quantity' => 100]);
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_insufficient_tg_rolls_back_job_and_worker_state(): void
    {
        config()->set('game.starter_tg', 20);
        $token = $this->register('poor-farmer@example.com');
        $user = User::where('email', 'poor-farmer@example.com')->firstOrFail();
        $workerId = DB::table('production_workers')->where('owner_user_id', $user->id)->value('id');
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/production/jobs', [
            'workerId' => $workerId, 'requestKey' => 'poor-job-001',
        ])->assertStatus(409)->assertJsonPath('message', 'Insufficient Terra Gold balance.');
        $this->assertDatabaseCount('production_jobs', 0);
        $this->assertDatabaseHas('production_workers', ['id' => $workerId, 'state' => 'idle']);
        $this->assertSame(20, app(TerraGoldLedger::class)->starterBalance($user));
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_produced_wheat_can_settle_through_internal_market(): void
    {
        $sellerToken = $this->register('seller@example.com');
        $this->register('buyer@example.com');
        $seller = User::where('email', 'seller@example.com')->firstOrFail();
        $buyer = User::where('email', 'buyer@example.com')->firstOrFail();
        $workerId = DB::table('production_workers')->where('owner_user_id', $seller->id)->value('id');
        Auth::forgetGuards();
        $jobId = $this->withToken($sellerToken)->postJson('/api/production/jobs', [
            'workerId' => $workerId, 'requestKey' => 'market-wheat-job',
        ])->assertOk()->json('job.id');
        $this->travel(10)->minutes();
        Auth::forgetGuards();
        $this->withToken($sellerToken)->postJson('/api/production/jobs/'.$jobId.'/complete')->assertOk();

        $market = app(MarketService::class);
        $sell = $market->place($seller, 'sell', 'wheat', 10, 20, 'produced-sell-1');
        $buy = $market->place($buyer, 'buy', 'wheat', 10, 20, 'produced-buy-01');
        $this->assertSame('filled', $buy->status);
        $this->assertDatabaseHas('market_fills', [
            'sell_order_id' => $sell->id, 'buy_order_id' => $buy->id, 'quantity' => 20,
        ]);
        $this->assertDatabaseHas('player_inventory', [
            'owner_user_id' => $seller->id, 'quantity' => 80, 'reserved_quantity' => 0,
        ]);
        $this->assertDatabaseHas('player_inventory', [
            'owner_user_id' => $buyer->id, 'quantity' => 20, 'reserved_quantity' => 0,
        ]);
        $this->assertSame(100_144, app(TerraGoldLedger::class)->starterBalance($seller));
        $this->assertSame(99_800, app(TerraGoldLedger::class)->starterBalance($buyer));
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_full_inventory_keeps_due_job_pending_without_duplicate_output(): void
    {
        config()->set('game.wheat_inventory_capacity', 100);
        $token = $this->register('full-farmer@example.com');
        $farmer = User::where('email', 'full-farmer@example.com')->firstOrFail();
        $workers = DB::table('production_workers')->where('owner_user_id', $farmer->id)->orderBy('id')->pluck('id');
        Auth::forgetGuards();
        $firstJobId = $this->withToken($token)->postJson('/api/production/jobs', [
            'workerId' => $workers[0], 'requestKey' => 'first-full-job',
        ])->assertOk()->json('job.id');
        Auth::forgetGuards();
        $secondJobId = $this->withToken($token)->postJson('/api/production/jobs', [
            'workerId' => $workers[1], 'requestKey' => 'second-full-job',
        ])->assertOk()->json('job.id');
        $this->travel(10)->minutes();
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/production/jobs/'.$firstJobId.'/complete')->assertOk();
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/production/jobs/'.$secondJobId.'/complete')
            ->assertStatus(409)->assertJsonPath('message', 'Wheat inventory capacity exceeded.');

        $this->assertDatabaseHas('production_jobs', ['id' => $secondJobId, 'status' => 'pending']);
        $this->assertDatabaseHas('production_workers', ['id' => $workers[1], 'state' => 'busy']);
        $this->assertDatabaseHas('player_inventory', ['owner_user_id' => $farmer->id, 'quantity' => 100]);
        $this->assertSame(99_900, app(TerraGoldLedger::class)->starterBalance($farmer));
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_open_buy_order_reserves_space_needed_by_due_production_job(): void
    {
        config()->set('game.wheat_inventory_capacity', 100);
        $token = $this->register('reserved-farmer@example.com');
        $farmer = User::where('email', 'reserved-farmer@example.com')->firstOrFail();
        $workerId = DB::table('production_workers')->where('owner_user_id', $farmer->id)->value('id');
        $market = app(MarketService::class);
        $buy = $market->place($farmer, 'buy', 'wheat', 10, 1, 'reserved-space-buy');
        Auth::forgetGuards();
        $jobId = $this->withToken($token)->postJson('/api/production/jobs', [
            'workerId' => $workerId, 'requestKey' => 'reserved-space-job',
        ])->assertOk()->json('job.id');
        $this->travel(10)->minutes();
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/production/jobs/'.$jobId.'/complete')
            ->assertStatus(409)->assertJsonPath('message', 'Wheat inventory capacity exceeded.');
        $this->assertDatabaseHas('production_jobs', ['id' => $jobId, 'status' => 'pending']);
        $this->assertTrue($market->cancel($farmer, (int) $buy->id));
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/production/jobs/'.$jobId.'/complete')->assertOk();
        $this->assertDatabaseHas('player_inventory', [
            'owner_user_id' => $farmer->id, 'quantity' => 100, 'buy_reserved_quantity' => 0,
        ]);
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_read_only_token_and_session_cannot_start_jobs(): void
    {
        $this->register('reader@example.com');
        $user = User::where('email', 'reader@example.com')->firstOrFail();
        $workerId = DB::table('production_workers')->where('owner_user_id', $user->id)->value('id');
        $readToken = $user->createToken('read-only', ['game:read'])->plainTextToken;
        Auth::forgetGuards();
        $this->withToken($readToken)->getJson('/api/production/state')->assertOk();
        Auth::forgetGuards();
        $this->withToken($readToken)->postJson('/api/production/jobs', [
            'workerId' => $workerId, 'requestKey' => 'reader-job-1',
        ])->assertForbidden();
        Auth::forgetGuards();
        $this->actingAs($user)->postJson('/api/production/jobs', [
            'workerId' => $workerId, 'requestKey' => 'session-job-1',
        ])->assertForbidden();
        $this->assertDatabaseCount('production_jobs', 0);
    }

    public function test_due_job_command_completes_once_after_server_time(): void
    {
        $this->travelTo(Carbon::parse('2026-12-21 10:00:00 UTC'));
        $token = $this->register('offline-farmer@example.com');
        $farmer = User::where('email', 'offline-farmer@example.com')->firstOrFail();
        $workerId = DB::table('production_workers')->where('owner_user_id', $farmer->id)->value('id');
        Auth::forgetGuards();
        $jobId = $this->withToken($token)->postJson('/api/production/jobs', [
            'workerId' => $workerId, 'requestKey' => 'offline-due-job',
        ])->assertOk()->json('job.id');

        $this->travel(9)->minutes();
        $this->assertSame(0, Artisan::call('production:complete-due'));
        $this->assertDatabaseHas('production_jobs', ['id' => $jobId, 'status' => 'pending']);
        $this->travel(1)->minutes();
        $this->assertSame(0, Artisan::call('production:complete-due'));
        $this->assertDatabaseHas('production_jobs', ['id' => $jobId, 'status' => 'completed']);
        $this->assertDatabaseHas('player_inventory', ['owner_user_id' => $farmer->id, 'quantity' => 100]);
        $this->assertSame(0, Artisan::call('production:complete-due'));
        $this->assertDatabaseHas('player_inventory', ['owner_user_id' => $farmer->id, 'quantity' => 100]);
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_due_job_command_defers_full_inventory_and_retries_after_space_frees(): void
    {
        config()->set('game.wheat_inventory_capacity', 100);
        $token = $this->register('retry-farmer@example.com');
        $farmer = User::where('email', 'retry-farmer@example.com')->firstOrFail();
        $workers = DB::table('production_workers')->where('owner_user_id', $farmer->id)->orderBy('id')->pluck('id');
        foreach ($workers as $index => $workerId) {
            Auth::forgetGuards();
            $this->withToken($token)->postJson('/api/production/jobs', [
                'workerId' => $workerId, 'requestKey' => 'retry-job-'.$index,
            ])->assertOk();
        }
        $this->travel(10)->minutes();
        $this->assertSame(0, Artisan::call('production:complete-due'));
        $this->assertSame(1, DB::table('production_jobs')->where('status', 'completed')->count());
        $pending = DB::table('production_jobs')->where('status', 'pending')->first();
        $this->assertNotNull($pending->next_attempt_at);
        $this->assertSame(0, Artisan::call('production:complete-due'));
        $this->assertSame(1, DB::table('production_jobs')->where('status', 'completed')->count());

        $buyer = User::factory()->create();
        app(TerraGoldLedger::class)->issueStarter($buyer);
        $market = app(MarketService::class);
        $market->place($farmer, 'sell', 'wheat', 10, 100, 'retry-wheat-sell');
        $market->place($buyer, 'buy', 'wheat', 10, 100, 'retry-wheat-buy');
        $this->assertDatabaseHas('player_inventory', ['owner_user_id' => $farmer->id, 'quantity' => 0]);
        $this->travel(5)->minutes();
        $this->assertSame(0, Artisan::call('production:complete-due'));
        $this->assertSame(2, DB::table('production_jobs')->where('status', 'completed')->count());
        $this->assertDatabaseHas('player_inventory', ['owner_user_id' => $farmer->id, 'quantity' => 100]);
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    private function register(string $email): string
    {
        return $this->postJson('/api/auth/register', [
            'name' => 'Farmer', 'email' => $email,
            'password' => 'a-long-test-password', 'password_confirmation' => 'a-long-test-password',
        ])->assertCreated()->json('token');
    }
}
