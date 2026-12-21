<?php

namespace Tests\Feature;

use App\Economy\TerraGoldLedger;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_creates_a_user_and_a_limited_token(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Test Player',
            'email' => '  PLAYER@EXAMPLE.COM  ',
            'password' => 'a-long-test-password',
            'password_confirmation' => 'a-long-test-password',
        ]);

        $response->assertCreated()->assertJsonPath('user.email', 'player@example.com')
            ->assertJsonPath('user.wallet.starterTG', 100_000)
            ->assertJsonPath('user.wallet.eligibleTG', 0)
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email', 'wallet']]);

        $user = User::where('email', 'player@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('a-long-test-password', $user->password));
        $this->assertSame(['game:read', 'game:play'], $user->tokens()->firstOrFail()->abilities);
        $this->assertNotNull($user->tokens()->firstOrFail()->expires_at);
        $this->assertDatabaseHas('tg_accounts', ['account_key' => 'system:issuer', 'balance_tg' => -100_000]);
        $this->assertDatabaseHas('tg_accounts', ['account_key' => 'player:'.$user->id.':starter', 'balance_tg' => 100_000]);
        $this->assertDatabaseCount('tg_transactions', 1);
        $this->assertDatabaseCount('tg_postings', 2);
        $ledger = app(TerraGoldLedger::class);
        $this->assertFalse($ledger->issueStarter($user));
        $this->assertTrue($ledger->reconcile());
    }

    public function test_login_me_and_logout_revoke_only_the_current_token(): void
    {
        User::factory()->create(['email' => 'player@example.com', 'password' => Hash::make('a-long-test-password')]);

        $this->postJson('/api/auth/login', ['email' => 'player@example.com', 'password' => 'wrong'])
            ->assertUnauthorized()->assertJsonPath('message', 'Invalid credentials.');

        $token = $this->postJson('/api/auth/login', [
            'email' => 'PLAYER@example.com', 'password' => 'a-long-test-password',
        ])->assertOk()->json('token');
        $otherToken = $this->postJson('/api/auth/login', [
            'email' => 'player@example.com', 'password' => 'a-long-test-password',
        ])->assertOk()->json('token');

        $this->withToken($token)->getJson('/api/auth/me')->assertOk()
            ->assertJsonPath('user.email', 'player@example.com')->assertJsonMissingPath('user.password');
        $this->withToken($token)->postJson('/api/auth/logout')->assertNoContent();
        $this->assertDatabaseCount('personal_access_tokens', 1);
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/auth/me')->assertUnauthorized();
        Auth::forgetGuards();
        $this->withToken($otherToken)->getJson('/api/auth/me')->assertOk();
    }

    public function test_unauthenticated_api_without_json_accept_returns_401(): void
    {
        $this->get('/api/production/state')->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthenticated.');
    }

    public function test_registration_validation_and_authentication_boundary(): void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized();
        $this->postJson('/api/auth/register', [
            'name' => 'Tampered', 'email' => 'tampered@example.com',
            'password' => 'a-long-test-password', 'password_confirmation' => 'a-long-test-password',
            'balanceTG' => 999_999_999,
        ])->assertUnprocessable()->assertJsonPath('message', 'Unexpected request fields.');
        $this->assertDatabaseCount('users', 0);
        $this->postJson('/api/auth/register', [
            'name' => 'Short Password', 'email' => 'first@example.com',
            'password' => 'short', 'password_confirmation' => 'short',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        User::factory()->create(['email' => 'first@example.com']);
        $this->postJson('/api/auth/register', [
            'name' => 'Duplicate', 'email' => 'FIRST@EXAMPLE.COM',
            'password' => 'a-long-test-password', 'password_confirmation' => 'a-long-test-password',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertDatabaseCount('users', 1);
    }

    public function test_login_attempts_are_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/auth/login', [
                'email' => 'missing@example.com', 'password' => 'wrong',
            ], ['REMOTE_ADDR' => '203.0.113.10'])->assertUnauthorized();
        }

        $this->postJson('/api/auth/login', [
            'email' => 'missing@example.com', 'password' => 'wrong',
        ], ['REMOTE_ADDR' => '203.0.113.10'])->assertTooManyRequests();
    }

    public function test_starter_cap_failure_rolls_back_registration(): void
    {
        config()->set('game.starter_issuance_cap_tg', 100_000);

        $payload = [
            'name' => 'First Player', 'email' => 'first@example.com',
            'password' => 'a-long-test-password', 'password_confirmation' => 'a-long-test-password',
        ];
        $this->postJson('/api/auth/register', $payload)->assertCreated();

        $payload['name'] = 'Second Player';
        $payload['email'] = 'second@example.com';
        $this->postJson('/api/auth/register', $payload)->assertStatus(503);

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('tg_transactions', 1);
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_reconciliation_detects_balance_tampering(): void
    {
        $user = User::factory()->create();
        $ledger = app(TerraGoldLedger::class);
        $ledger->issueStarter($user);
        DB::table('tg_accounts')->where('account_key', 'player:'.$user->id.':starter')
            ->update(['balance_tg' => 99_999]);
        DB::table('tg_accounts')->where('account_key', 'system:issuer')
            ->update(['balance_tg' => -99_999]);

        $this->expectException(RuntimeException::class);
        $ledger->reconcile();
    }
}
