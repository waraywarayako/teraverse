<?php

namespace Tests\Feature;

use App\Economy\MarketReviewerRoles;
use App\Economy\StarterPlotLease;
use App\Economy\TerraGoldLedger;
use App\Economy\WheatProductionService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class BrowserEconomyTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_browser_can_buy_wheat_and_complete_a_timed_job_once(): void
    {
        $player = User::factory()->create();
        $ledger = app(TerraGoldLedger::class);
        $ledger->issueStarter($player);
        app(WheatProductionService::class)->grantStarterWorkers($player);
        app(StarterPlotLease::class)->grant($player);
        $workerId = DB::table('production_workers')->where('owner_user_id', $player->id)->value('id');
        $this->actingAs($player, 'web');

        $this->get('/play')->assertOk()->assertSee('Buy wheat')->assertSee('Start wheat job')
            ->assertSee('hand hoe: usable')->assertSee('wheat seed units remain')
            ->assertSee('100,000')
            ->assertSee('2 TG hand-hoe upkeep, 3 TG worker labor and 40 TG general operations')
            ->assertSee('used 0 times')->assertSee('20 of 20 jobs left before repair')
            ->assertDontSee('Repair hand hoe');
        $purchase = ['quantity' => 5, 'requestKey' => 'browser-buy-0001'];
        $this->post('/play/supply/wheat/purchase', $purchase)->assertRedirect('/play');
        $this->post('/play/supply/wheat/purchase', $purchase)->assertRedirect('/play');
        $this->assertDatabaseCount('npc_supply_purchases', 1);
        $this->assertDatabaseHas('player_inventory', ['owner_user_id' => $player->id, 'quantity' => 5]);
        $this->assertSame(99_950, $ledger->starterBalance($player));

        $start = ['workerId' => $workerId, 'requestKey' => 'browser-job-0001'];
        $this->post('/play/production/jobs', $start)->assertRedirect('/play');
        $this->post('/play/production/jobs', $start)->assertRedirect('/play');
        $jobId = DB::table('production_jobs')->where('owner_user_id', $player->id)->value('id');
        $this->assertDatabaseCount('production_jobs', 1);
        $this->assertSame(99_900, $ledger->starterBalance($player));
        $this->get('/play')->assertOk()->assertSee('busy')->assertSee('used 1 time;')->assertDontSee('Repair hand hoe')
            ->assertSee('including 2 TG tool upkeep and 3 TG labor')->assertDontSee('Collect wheat');
        $this->from('/play')->post('/play/production/jobs/'.$jobId.'/complete')
            ->assertRedirect('/play')->assertSessionHasErrors('action');
        $this->assertDatabaseHas('production_jobs', ['id' => $jobId, 'status' => 'pending']);

        $this->travel(11)->minutes();
        $this->get('/play')->assertOk()->assertSee('Collect wheat');
        $this->post('/play/production/jobs/'.$jobId.'/complete')->assertRedirect('/play');
        $this->post('/play/production/jobs/'.$jobId.'/complete')->assertRedirect('/play');
        $this->assertDatabaseHas('player_inventory', ['owner_user_id' => $player->id, 'quantity' => 105]);
        $this->assertDatabaseHas('production_workers', ['id' => $workerId, 'state' => 'idle']);
        $this->assertDatabaseHas('production_jobs', ['id' => $jobId, 'status' => 'completed']);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertTrue($ledger->reconcile());
        $this->get('/play')->assertOk()->assertSee('105')->assertSee('99,900')
            ->assertSee('Recent wallet activity')->assertSee('wheat production cost')
            ->assertSee('npc wheat supply');
        $this->assertSame([-50, -50, 100_000], array_column($ledger->recentEntries($player), 'deltaTG'));
    }

    public function test_world_view_polling_does_not_use_up_the_player_action_limit(): void
    {
        $player = User::factory()->create();
        app(TerraGoldLedger::class)->issueStarter($player);
        $this->actingAs($player, 'web');

        for ($poll = 0; $poll < 12; $poll++) {
            $this->getJson('/play/world')->assertOk();
        }

        $purchase = ['quantity' => 1, 'requestKey' => 'poll-limit-0001'];
        for ($action = 0; $action < 10; $action++) {
            $this->post('/play/supply/wheat/purchase', $purchase)->assertRedirect('/play');
        }
        $this->post('/play/supply/wheat/purchase', $purchase)->assertTooManyRequests();
        $this->getJson('/play/world')->assertOk();
    }

    public function test_browser_can_buy_prepaid_seeds_and_start_an_owned_input_job(): void
    {
        $player = User::factory()->create();
        $ledger = app(TerraGoldLedger::class);
        $ledger->issueStarter($player);
        app(WheatProductionService::class)->grantStarterWorkers($player);
        app(StarterPlotLease::class)->grant($player);
        $workerId = DB::table('production_workers')->where('owner_user_id', $player->id)->value('id');
        $seedProductId = DB::table('market_products')->where('code', 'wheat-seed')->value('id');
        $this->actingAs($player, 'web');

        $this->get('/play')->assertOk()->assertSee('Buy wheat seeds')
            ->assertSee('Owned wheat seeds');
        $this->post('/play/supply/wheat-seeds/purchase', [
            'quantity' => 1, 'requestKey' => 'browser-seed-buy-1',
        ])->assertRedirect('/play');
        $this->assertDatabaseHas('player_inventory', [
            'owner_user_id' => $player->id, 'product_id' => $seedProductId, 'quantity' => 1,
        ]);
        $this->assertSame(99_995, $ledger->starterBalance($player));

        $this->post('/play/production/jobs', [
            'workerId' => $workerId, 'requestKey' => 'browser-owned-job-1',
        ])->assertRedirect('/play');
        $this->assertDatabaseHas('production_jobs', [
            'owner_user_id' => $player->id, 'worker_id' => $workerId,
            'input_source' => 'owned', 'cost_tg' => 45,
        ]);
        $this->assertSame(99_950, $ledger->starterBalance($player));
        $this->get('/play')->assertOk()->assertSee('seed used: 1 (owned)');
        $this->assertTrue($ledger->reconcile());
    }

    public function test_browser_actions_require_a_player_session_and_reject_tampering(): void
    {
        $this->post('/play/supply/wheat/purchase', [
            'quantity' => 1, 'requestKey' => 'guest-buy-0001',
        ])->assertUnauthorized();
        $this->assertDatabaseCount('npc_supply_purchases', 0);

        $player = User::factory()->create();
        $other = User::factory()->create();
        $ledger = app(TerraGoldLedger::class);
        $ledger->issueStarter($player);
        app(WheatProductionService::class)->grantStarterWorkers($other);
        $otherWorker = DB::table('production_workers')->where('owner_user_id', $other->id)->value('id');
        $this->actingAs($player, 'web');

        $this->from('/play')->post('/play/supply/wheat/purchase', [
            'quantity' => 1, 'requestKey' => 'tampered-buy-0001', 'unitPriceTG' => 1,
        ])->assertRedirect('/play')->assertSessionHasErrors('action');
        $this->from('/play')->post('/play/production/jobs', [
            'workerId' => $otherWorker, 'requestKey' => 'other-worker-0001',
        ])->assertRedirect('/play')->assertSessionHasErrors('action');
        $this->assertDatabaseCount('npc_supply_purchases', 0);
        $this->assertDatabaseCount('production_jobs', 0);
        $this->assertSame(100_000, $ledger->starterBalance($player));

        app(MarketReviewerRoles::class)->grant($player, 'Local admin test grant', MarketReviewerRoles::ROLE_ADMIN);
        $this->get('/play')->assertForbidden();
        $this->post('/play/supply/wheat/purchase', [
            'quantity' => 1, 'requestKey' => 'admin-buy-0001',
        ])->assertForbidden();
    }

    public function test_recent_wallet_activity_is_bounded_and_owner_scoped(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $ledger = app(TerraGoldLedger::class);
        $ledger->issueStarter($first);
        $ledger->issueStarter($second);

        $entries = $ledger->recentEntries($first, 1);
        $this->assertCount(1, $entries);
        $this->assertSame('player:'.$first->id.':starter', $entries[0]['accountKey']);
        $this->assertSame(100_000, $entries[0]['deltaTG']);
        $this->assertCount(1, $ledger->recentEntries($second, 10));

        $this->expectException(RuntimeException::class);
        $ledger->recentEntries($first, 51);
    }
}
