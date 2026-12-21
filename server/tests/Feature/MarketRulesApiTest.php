<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class MarketRulesApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_operator_export_uses_current_published_market_rules(): void
    {
        $this->assertSame(0, Artisan::call('market:export-wheat-rules'));
        $rules = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('market-3', $rules['rulesVersion']);
        $this->assertSame(1, $rules['minUnitPriceTG']);
        $this->assertSame(200, $rules['maxUnitPriceTG']);
        $this->assertSame('wheat', $rules['product']);
    }

    public function test_authenticated_reader_sees_current_wheat_limits(): void
    {
        $this->getJson('/api/market/wheat/rules')->assertUnauthorized();
        $token = $this->postJson('/api/auth/register', [
            'name' => 'Market Reader',
            'email' => 'reader@example.com',
            'password' => 'a-long-test-password',
            'password_confirmation' => 'a-long-test-password',
        ])->assertCreated()->json('token');

        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/market/wheat/rules')->assertOk()
            ->assertJsonPath('product', 'wheat')
            ->assertJsonPath('rulesVersion', 'market-3')
            ->assertJsonPath('minUnitPriceTG', 1)
            ->assertJsonPath('maxUnitPriceTG', 200)
            ->assertJsonPath('maxOrderQuantity', 1_000)
            ->assertJsonPath('maxOrdersPerHour', 100)
            ->assertJsonPath('saleTaxBps', 200)
            ->assertJsonPath('marketFeeBps', 100)
            ->assertJsonPath('inventoryCapacity', 1_000_000);

        $playOnly = User::where('email', 'reader@example.com')->firstOrFail()
            ->createToken('play-only', ['game:play'])->plainTextToken;
        Auth::forgetGuards();
        $this->withToken($playOnly)->getJson('/api/market/wheat/rules')->assertForbidden();
    }
}
