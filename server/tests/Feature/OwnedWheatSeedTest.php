<?php

namespace Tests\Feature;

use App\Economy\TerraGoldLedger;
use App\Economy\WheatSeedRestock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OwnedWheatSeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_prepaid_owned_seeds_are_consumed_once_without_a_second_seed_charge(): void
    {
        $this->getJson('/api/supply/wheat-seeds')->assertUnauthorized();
        $token = $this->register('owned-seeds@example.com');
        $farmer = User::where('email', 'owned-seeds@example.com')->firstOrFail();
        $seedProductId = DB::table('market_products')->where('code', 'wheat-seed')->value('id');
        $workers = DB::table('production_workers')->where('owner_user_id', $farmer->id)
            ->orderBy('starter_slot')->pluck('id');

        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/supply/wheat-seeds')->assertOk()
            ->assertJsonPath('availableQuantity', 100_000)->assertJsonPath('unitPriceTG', 5);
        Auth::forgetGuards();
        $purchase = $this->withToken($token)->postJson('/api/supply/wheat-seeds/purchase', [
            'quantity' => 2, 'requestKey' => 'owned-seed-buy-001',
        ])->assertOk()->assertJsonPath('product', 'wheat-seed')->assertJsonPath('totalTG', 10);
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/supply/wheat-seeds/purchase', [
            'quantity' => 2, 'requestKey' => 'owned-seed-buy-001',
        ])->assertOk()->assertJsonPath('purchaseId', $purchase->json('purchaseId'));
        $this->assertDatabaseCount('npc_supply_purchases', 1);
        $this->assertDatabaseHas('npc_supplies', ['product_id' => $seedProductId, 'available_quantity' => 99_998]);
        $this->assertDatabaseHas('player_inventory', [
            'owner_user_id' => $farmer->id, 'product_id' => $seedProductId, 'quantity' => 2,
        ]);
        $this->assertSame(99_990, app(TerraGoldLedger::class)->starterBalance($farmer));

        Auth::forgetGuards();
        $first = $this->withToken($token)->postJson('/api/production/jobs', [
            'workerId' => $workers[0], 'requestKey' => 'owned-seed-job-001',
        ])->assertOk()->assertJsonPath('job.costTG', 45)
            ->assertJsonPath('job.inputSource', 'owned');
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/production/jobs', [
            'workerId' => $workers[0], 'requestKey' => 'owned-seed-job-001',
        ])->assertOk()->assertJsonPath('job.id', $first->json('job.id'));
        $this->assertDatabaseHas('player_inventory', [
            'owner_user_id' => $farmer->id, 'product_id' => $seedProductId, 'quantity' => 1,
        ]);
        $this->assertDatabaseHas('npc_supplies', ['product_id' => $seedProductId, 'available_quantity' => 99_998]);
        $this->assertSame(99_945, app(TerraGoldLedger::class)->starterBalance($farmer));

        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/production/jobs', [
            'workerId' => $workers[1], 'requestKey' => 'owned-seed-job-002',
        ])->assertOk()->assertJsonPath('job.costTG', 45)
            ->assertJsonPath('job.inputSource', 'owned');
        $this->assertDatabaseHas('player_inventory', [
            'owner_user_id' => $farmer->id, 'product_id' => $seedProductId, 'quantity' => 0,
        ]);
        $this->assertSame(99_900, app(TerraGoldLedger::class)->starterBalance($farmer));
        $this->assertDatabaseHas('tg_accounts', ['account_key' => 'system:npc-wheat-seed:starter', 'balance_tg' => 10]);
        $this->assertDatabaseHas('tg_accounts', ['account_key' => 'system:wheat-production:starter', 'balance_tg' => 80]);
        $this->assertDatabaseHas('tg_accounts', ['account_key' => 'system:wheat-tool-upkeep:starter', 'balance_tg' => 4]);
        $this->assertDatabaseHas('tg_accounts', ['account_key' => 'system:wheat-labor:starter', 'balance_tg' => 6]);
        $stock = app(WheatSeedRestock::class)->status();
        $this->assertSame(0, $stock['consumedInJobs']);
        $this->assertSame(2, $stock['consumedOwnedSeeds']);
        $this->assertTrue($stock['reconciles']);
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_owned_seed_works_with_empty_depot_and_next_job_uses_restocked_depot(): void
    {
        $token = $this->register('seed-fallback@example.com');
        $farmer = User::where('email', 'seed-fallback@example.com')->firstOrFail();
        $seedProductId = DB::table('market_products')->where('code', 'wheat-seed')->value('id');
        $workers = DB::table('production_workers')->where('owner_user_id', $farmer->id)
            ->orderBy('starter_slot')->pluck('id');
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/supply/wheat-seeds/purchase', [
            'quantity' => 1, 'requestKey' => 'fallback-seed-buy-001',
        ])->assertOk();
        DB::table('npc_supplies')->where('product_id', $seedProductId)->update(['available_quantity' => 0]);

        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/production/jobs', [
            'workerId' => $workers[0], 'requestKey' => 'fallback-owned-job',
        ])->assertOk()->assertJsonPath('job.inputSource', 'owned')
            ->assertJsonPath('job.costTG', 45);
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/production/jobs', [
            'workerId' => $workers[1], 'requestKey' => 'fallback-empty-job',
        ])->assertStatus(409)->assertJsonPath('message', 'NPC wheat seed stock is exhausted.');
        $this->assertSame(99_950, app(TerraGoldLedger::class)->starterBalance($farmer));

        app(WheatSeedRestock::class)->restock(1, 'fallback-restock-001', 'Local fallback test');
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/production/jobs', [
            'workerId' => $workers[1], 'requestKey' => 'fallback-depot-job',
        ])->assertOk()->assertJsonPath('job.inputSource', 'depot')
            ->assertJsonPath('job.costTG', 50);
        $this->assertSame(99_900, app(TerraGoldLedger::class)->starterBalance($farmer));
        $this->assertFalse(app(WheatSeedRestock::class)->status()['reconciles']);
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_seed_purchase_enforces_capacity_bearer_scope_and_product_bound_replay(): void
    {
        config()->set('game.wheat_seed_inventory_capacity', 1);
        $token = $this->register('seed-cap@example.com');
        $farmer = User::where('email', 'seed-cap@example.com')->firstOrFail();
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/supply/wheat-seeds/purchase', [
            'quantity' => 2, 'requestKey' => 'seed-over-cap-001',
        ])->assertStatus(409)->assertJsonPath('message', 'Wheat seed inventory capacity exceeded.');
        $this->assertDatabaseCount('npc_supply_purchases', 0);
        $this->assertSame(100_000, app(TerraGoldLedger::class)->starterBalance($farmer));

        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/supply/wheat-seeds/purchase', [
            'quantity' => 1, 'requestKey' => 'seed-valid-buy-001', 'unitPriceTG' => 1,
        ])->assertUnprocessable();
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/supply/wheat-seeds/purchase', [
            'quantity' => 1, 'requestKey' => 'seed-valid-buy-001',
        ])->assertOk();
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/supply/wheat/purchase', [
            'quantity' => 1, 'requestKey' => 'seed-valid-buy-001',
        ])->assertStatus(409)->assertJsonPath('message', 'Supply request key was reused with different terms.');
        $this->assertDatabaseCount('npc_supply_purchases', 1);

        $readToken = $farmer->createToken('read-seeds', ['game:read'])->plainTextToken;
        Auth::forgetGuards();
        $this->withToken($readToken)->getJson('/api/supply/wheat-seeds')->assertOk();
        Auth::forgetGuards();
        $this->withToken($readToken)->postJson('/api/supply/wheat-seeds/purchase', [
            'quantity' => 1, 'requestKey' => 'seed-read-only-01',
        ])->assertForbidden();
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
