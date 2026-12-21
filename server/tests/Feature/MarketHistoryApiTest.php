<?php

namespace Tests\Feature;

use App\Economy\MarketService;
use App\Economy\TerraGoldLedger;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MarketHistoryApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_history_requires_read_access_and_a_bounded_period(): void
    {
        $this->getJson('/api/market/wheat/history')->assertUnauthorized();
        $reader = User::factory()->create();
        $readToken = $reader->createToken('reader', ['game:read'])->plainTextToken;
        $playToken = $reader->createToken('player', ['game:play'])->plainTextToken;

        Auth::forgetGuards();
        $this->withToken($playToken)->getJson('/api/market/wheat/history')->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($readToken)->getJson('/api/market/wheat/history')->assertOk()
            ->assertJsonPath('product', 'wheat')
            ->assertJsonPath('periodDays', 7)
            ->assertJsonPath('days', []);

        foreach (['0', '31', 'abc', '1.5'] as $invalid) {
            Auth::forgetGuards();
            $this->withToken($readToken)->getJson('/api/market/wheat/history?days='.$invalid)->assertUnprocessable();
        }
        Auth::forgetGuards();
        $this->withToken($readToken)->getJson('/api/market/wheat/history?owner=1')->assertUnprocessable();
    }

    public function test_history_aggregates_only_settled_fills_by_utc_day(): void
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $ledger = app(TerraGoldLedger::class);
        $ledger->issueStarter($seller);
        $ledger->issueStarter($buyer);
        DB::table('player_inventory')->insert([
            'owner_user_id' => $seller->id,
            'product_id' => DB::table('market_products')->where('code', 'wheat')->value('id'),
            'quantity' => 20,
            'reserved_quantity' => 0,
        ]);

        $market = app(MarketService::class);
        foreach ([[5, 2], [10, 2], [20, 3], [10, 1]] as $index => [$price, $quantity]) {
            $market->place($seller, 'sell', 'wheat', $price, $quantity, 'history-sell-'.$index);
            $market->place($buyer, 'buy', 'wheat', $price, $quantity, 'history-buy-'.$index);
        }
        $fillIds = DB::table('market_fills')->orderBy('id')->pluck('id');
        DB::table('market_fills')->where('id', $fillIds[0])->update(['created_at' => now('UTC')->subDays(8)]);
        DB::table('market_fills')->where('id', $fillIds[1])->update(['created_at' => now('UTC')->subDay()]);

        $token = $buyer->createToken('reader', ['game:read'])->plainTextToken;
        Auth::forgetGuards();
        $response = $this->withToken($token)->getJson('/api/market/wheat/history?days=7')->assertOk();
        $response->assertJsonPath('periodDays', 7)
            ->assertJsonPath('fromDate', now('UTC')->subDays(6)->toDateString())
            ->assertJsonPath('throughDate', now('UTC')->toDateString())
            ->assertJsonCount(2, 'days')
            ->assertJsonPath('days.0.date', now('UTC')->subDay()->toDateString())
            ->assertJsonPath('days.0.fillCount', 1)
            ->assertJsonPath('days.0.volume', 2)
            ->assertJsonPath('days.0.grossTG', 20)
            ->assertJsonPath('days.0.volumeWeightedPriceTG', 10)
            ->assertJsonPath('days.1.date', now('UTC')->toDateString())
            ->assertJsonPath('days.1.fillCount', 2)
            ->assertJsonPath('days.1.volume', 4)
            ->assertJsonPath('days.1.grossTG', 70)
            ->assertJsonPath('days.1.lowUnitPriceTG', 10)
            ->assertJsonPath('days.1.highUnitPriceTG', 20)
            ->assertJsonPath('days.1.volumeWeightedPriceTG', 17);
        $this->assertArrayNotHasKey('ownerUserId', $response->json('days.1'));

        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/market/wheat/history?days=9')->assertOk()
            ->assertJsonCount(3, 'days')
            ->assertJsonPath('days.0.lowUnitPriceTG', 5);
        $this->assertTrue($ledger->reconcile());
    }
}
