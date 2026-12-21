<?php

namespace Tests\Feature;

use App\Economy\TerraGoldLedger;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NpcSupplyApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_purchase_moves_finite_wheat_and_tg_once(): void
    {
        $this->getJson('/api/supply/wheat')->assertUnauthorized();
        $this->postJson('/api/supply/wheat/purchase', [
            'quantity' => 5, 'requestKey' => 'wheat-buy-001',
        ])->assertUnauthorized();

        $token = $this->register('buyer@example.com');
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/supply/wheat')->assertOk()
            ->assertJsonPath('availableQuantity', 10_000)
            ->assertJsonPath('unitPriceTG', 10);
        Auth::forgetGuards();
        $first = $this->withToken($token)->postJson('/api/supply/wheat/purchase', [
            'quantity' => 5, 'requestKey' => 'wheat-buy-001',
        ])->assertOk()->assertJsonPath('totalTG', 50);
        Auth::forgetGuards();
        $replay = $this->withToken($token)->postJson('/api/supply/wheat/purchase', [
            'quantity' => 5, 'requestKey' => 'wheat-buy-001',
        ])->assertOk();
        $this->assertSame($first->json('purchaseId'), $replay->json('purchaseId'));

        $buyer = User::where('email', 'buyer@example.com')->firstOrFail();
        $this->assertDatabaseHas('npc_supplies', ['available_quantity' => 9_995]);
        $this->assertDatabaseHas('player_inventory', ['owner_user_id' => $buyer->id, 'quantity' => 5]);
        $this->assertDatabaseHas('tg_accounts', ['account_key' => 'system:npc-wheat:starter', 'balance_tg' => 50]);
        $this->assertSame(99_950, app(TerraGoldLedger::class)->starterBalance($buyer));
        $this->assertDatabaseCount('npc_supply_purchases', 1);
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());

        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/supply/wheat/purchase', [
            'quantity' => 6, 'requestKey' => 'wheat-buy-001',
        ])->assertStatus(409);
        $this->assertDatabaseCount('npc_supply_purchases', 1);
    }

    public function test_purchase_rejects_insufficient_tg_stock_and_client_tampering(): void
    {
        config()->set('game.starter_tg', 5);
        $token = $this->register('low-funds@example.com');
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/supply/wheat/purchase', [
            'quantity' => 1, 'requestKey' => 'too-poor-001',
        ])->assertStatus(409)->assertJsonPath('message', 'Insufficient Terra Gold balance.');
        $this->assertDatabaseHas('npc_supplies', ['available_quantity' => 10_000]);
        $this->assertDatabaseCount('npc_supply_purchases', 0);

        config()->set('game.starter_tg', 100_000);
        $fundedToken = $this->register('funded@example.com');
        DB::table('npc_supplies')->update(['available_quantity' => 2]);
        Auth::forgetGuards();
        $this->withToken($fundedToken)->postJson('/api/supply/wheat/purchase', [
            'quantity' => 3, 'requestKey' => 'too-many-001',
        ])->assertStatus(409)->assertJsonPath('message', 'NPC wheat stock is exhausted.');
        Auth::forgetGuards();
        $this->withToken($fundedToken)->postJson('/api/supply/wheat/purchase', [
            'quantity' => 2, 'requestKey' => 'exact-stock', 'unitPriceTG' => 1,
        ])->assertUnprocessable();
        Auth::forgetGuards();
        $this->withToken($fundedToken)->postJson('/api/supply/wheat/purchase', [
            'quantity' => 2, 'requestKey' => 'exact-stock',
        ])->assertOk()->assertJsonPath('totalTG', 20);
        $this->assertDatabaseHas('npc_supplies', ['available_quantity' => 0]);
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_read_only_token_cannot_buy_stock(): void
    {
        $this->register('reader@example.com');
        $user = User::where('email', 'reader@example.com')->firstOrFail();
        $readToken = $user->createToken('read-only', ['game:read'])->plainTextToken;
        Auth::forgetGuards();
        $this->withToken($readToken)->getJson('/api/supply/wheat')->assertOk();
        Auth::forgetGuards();
        $this->withToken($readToken)->postJson('/api/supply/wheat/purchase', [
            'quantity' => 1, 'requestKey' => 'reader-buy-1',
        ])->assertForbidden();
        $this->assertDatabaseCount('npc_supply_purchases', 0);
    }

    public function test_purchase_capacity_failure_rolls_back_stock_and_tg(): void
    {
        config()->set('game.wheat_inventory_capacity', 3);
        $token = $this->register('capacity@example.com');
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/supply/wheat/purchase', [
            'quantity' => 4, 'requestKey' => 'over-capacity-01',
        ])->assertStatus(409)->assertJsonPath('message', 'Wheat inventory capacity exceeded.');
        $buyer = User::where('email', 'capacity@example.com')->firstOrFail();
        $this->assertDatabaseHas('npc_supplies', ['available_quantity' => 10_000]);
        $this->assertSame(100_000, app(TerraGoldLedger::class)->starterBalance($buyer));
        $this->assertDatabaseCount('npc_supply_purchases', 0);
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/supply/wheat/purchase', [
            'quantity' => 3, 'requestKey' => 'within-capacity',
        ])->assertOk();
        $this->assertDatabaseHas('player_inventory', ['owner_user_id' => $buyer->id, 'quantity' => 3]);
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_session_authentication_does_not_bypass_bearer_purchase_ability(): void
    {
        $this->register('session@example.com');
        $user = User::where('email', 'session@example.com')->firstOrFail();
        Auth::forgetGuards();
        $this->actingAs($user)->postJson('/api/supply/wheat/purchase', [
            'quantity' => 1, 'requestKey' => 'session-buy-1',
        ])->assertForbidden();
        $this->assertDatabaseCount('npc_supply_purchases', 0);
    }

    private function register(string $email): string
    {
        return $this->postJson('/api/auth/register', [
            'name' => 'Player', 'email' => $email,
            'password' => 'a-long-test-password', 'password_confirmation' => 'a-long-test-password',
        ])->assertCreated()->json('token');
    }
}
