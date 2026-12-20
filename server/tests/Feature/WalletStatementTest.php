<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class WalletStatementTest extends TestCase
{
    use RefreshDatabase;

    public function test_statement_is_authenticated_scoped_and_auditable(): void
    {
        $this->getJson('/api/wallet/statement')->assertUnauthorized();

        $firstToken = $this->postJson('/api/auth/register', [
            'name' => 'First', 'email' => 'first@example.com',
            'password' => 'a-long-test-password', 'password_confirmation' => 'a-long-test-password',
        ])->assertCreated()->json('token');
        $secondToken = $this->postJson('/api/auth/register', [
            'name' => 'Second', 'email' => 'second@example.com',
            'password' => 'a-long-test-password', 'password_confirmation' => 'a-long-test-password',
        ])->assertCreated()->json('token');

        Auth::forgetGuards();
        $first = $this->withToken($firstToken)->getJson('/api/wallet/statement?user_id=2')->assertOk()
            ->assertJsonPath('totalTG', 100_000)
            ->assertJsonPath('starterTG', 100_000)
            ->assertJsonPath('eligibleTG', 0)
            ->assertJsonPath('entries.0.reason', 'capped-starter-issuance')
            ->assertJsonPath('entries.0.origin', 'starter')
            ->assertJsonPath('entries.0.deltaTG', 100_000)
            ->assertJsonPath('entries.0.rulesVersion', 'starter-ledger-1');
        $this->assertCount(1, $first->json('entries'));

        Auth::forgetGuards();
        $second = $this->withToken($secondToken)->getJson('/api/wallet/statement')->assertOk();
        $this->assertCount(1, $second->json('entries'));
        $this->assertNotSame($first->json('entries.0.id'), $second->json('entries.0.id'));

        $user = User::where('email', 'first@example.com')->firstOrFail();
        $limitedToken = $user->createToken('no-read', [])->plainTextToken;
        Auth::forgetGuards();
        $this->withToken($limitedToken)->getJson('/api/wallet/statement')->assertForbidden();
    }
}
