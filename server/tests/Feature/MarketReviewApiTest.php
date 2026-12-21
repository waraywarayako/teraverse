<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MarketReviewApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_proposal_approver_grant_is_audited_and_login_scopes_the_token(): void
    {
        $user = User::factory()->create([
            'email' => 'proposal-approver@example.com',
            'password' => Hash::make('a-long-test-password'),
        ]);
        $this->assertSame(0, Artisan::call('market:reviewer-role', [
            'email' => $user->email, 'action' => 'grant', '--role' => 'market_proposal_approver',
            '--reason' => 'Local proposal approval grant',
        ]));
        $this->assertDatabaseHas('role_assignment_events', [
            'user_id' => $user->id, 'role_code' => 'market_proposal_approver', 'action' => 'granted',
        ]);
        $this->postJson('/api/auth/login', [
            'email' => $user->email, 'password' => 'a-long-test-password',
        ])->assertOk();
        $this->assertNotContains('market:proposal-decide', $user->tokens()->latest('id')->firstOrFail()->abilities);

        $this->assertSame(0, Artisan::call('market:reviewer-role', [
            'email' => $user->email, 'action' => 'grant', '--reason' => 'Local reviewer grant',
        ]));
        $this->postJson('/api/auth/login', [
            'email' => $user->email, 'password' => 'a-long-test-password',
        ])->assertOk();
        $this->assertContains('market:proposal-decide', $user->tokens()->latest('id')->firstOrFail()->abilities);
        $this->assertSame(0, Artisan::call('market:reviewer-role', [
            'email' => $user->email, 'action' => 'revoke', '--role' => 'market_proposal_approver',
            '--reason' => 'Local proposal approval revoke',
        ]));
    }

    public function test_local_appeal_decider_grant_is_audited_and_login_scopes_the_token(): void
    {
        $user = User::factory()->create([
            'email' => 'appeal-decider@example.com',
            'password' => Hash::make('a-long-test-password'),
        ]);
        $command = ['email' => $user->email, 'action' => 'grant',
            '--role' => 'market_appeal_decider', '--reason' => 'Local appeal decision grant'];
        $this->assertSame(0, Artisan::call('market:reviewer-role', $command));
        $this->assertDatabaseHas('role_assignment_events', [
            'user_id' => $user->id, 'role_code' => 'market_appeal_decider', 'action' => 'granted',
        ]);
        $this->postJson('/api/auth/login', [
            'email' => $user->email, 'password' => 'a-long-test-password',
        ])->assertOk();
        $this->assertNotContains('market:appeal-decide', $user->tokens()->latest('id')->firstOrFail()->abilities);

        $this->assertSame(0, Artisan::call('market:reviewer-role', [
            'email' => $user->email, 'action' => 'grant', '--reason' => 'Local reviewer grant',
        ]));
        $this->postJson('/api/auth/login', [
            'email' => $user->email, 'password' => 'a-long-test-password',
        ])->assertOk();
        $abilities = $user->tokens()->latest('id')->firstOrFail()->abilities;
        $this->assertContains('market:review', $abilities);
        $this->assertContains('market:appeal-decide', $abilities);
        $this->assertSame(0, Artisan::call('market:reviewer-role', [
            'email' => $user->email, 'action' => 'revoke', '--role' => 'market_appeal_decider',
            '--reason' => 'Local decision revoke',
        ]));
        $this->assertSame(1, Artisan::call('market:reviewer-role', [
            'email' => $user->email, 'action' => 'grant', '--role' => 'unknown',
            '--reason' => 'Unsupported role attempt',
        ]));
    }

    public function test_only_a_current_reviewer_role_and_bearer_ability_can_dismiss_a_case_once(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $first = User::factory()->create();
        $second = User::factory()->create();
        $reviewer = User::factory()->create([
            'email' => 'reviewer@example.com',
            'password' => Hash::make('a-long-test-password'),
        ]);
        $caseId = DB::table('market_review_cases')->insertGetId([
            'lower_user_id' => min($first->id, $second->id),
            'higher_user_id' => max($first->id, $second->id),
            'status' => 'open',
            'last_fill_id' => 1,
            'fill_count' => 3,
            'volume' => 3,
            'evidence_hash' => str_repeat('a', 64),
            'reasons' => json_encode(['repeated-pair'], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $path = '/api/admin/market/review-cases';
        $this->getJson($path)->assertUnauthorized();
        $this->getJson($path.'/'.$caseId.'/evidence')->assertUnauthorized();
        $this->postJson($path.'/'.$caseId.'/dismiss', ['reason' => 'False positive review'])->assertUnauthorized();

        $gameOnly = $reviewer->createToken('game-only', ['game:read', 'game:play'])->plainTextToken;
        $reviewOnly = $reviewer->createToken('review-only', ['market:review'])->plainTextToken;
        Auth::forgetGuards();
        $this->withToken($reviewOnly)->getJson($path)->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($reviewOnly)->getJson($path.'/'.$caseId.'/evidence')->assertForbidden();

        $this->assertSame(0, Artisan::call('market:reviewer-role', [
            'email' => 'REVIEWER@example.com', 'action' => 'grant', '--reason' => 'Local reviewer test grant',
        ]));
        $this->assertDatabaseHas('role_assignment_events', [
            'user_id' => $reviewer->id, 'action' => 'granted',
        ]);
        Auth::forgetGuards();
        $this->withToken($gameOnly)->getJson($path)->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($gameOnly)->getJson($path.'/'.$caseId.'/evidence')->assertForbidden();

        $token = $this->postJson('/api/auth/login', [
            'email' => 'reviewer@example.com', 'password' => 'a-long-test-password',
        ])->assertOk()->json('token');
        $this->assertContains('market:review', $reviewer->tokens()->latest('id')->firstOrFail()->abilities);
        Auth::forgetGuards();
        $this->withToken($token)->getJson($path)->assertOk()
            ->assertJsonCount(1, 'cases')
            ->assertJsonPath('cases.0.id', $caseId)
            ->assertJsonPath('cases.0.reasons.0', 'repeated-pair');
        Auth::forgetGuards();
        $this->withToken($token)->getJson($path.'/'.$caseId.'/evidence')->assertStatus(409);
        Auth::forgetGuards();
        $this->withToken($token)->getJson($path.'/'.$caseId.'/evidence?limit=0')->assertUnprocessable();
        Auth::forgetGuards();
        $this->withToken($token)->getJson($path.'/'.$caseId.'/evidence?beforeId=2')->assertUnprocessable();
        Auth::forgetGuards();
        $this->withToken($token)->getJson($path.'/'.$caseId.'/evidence?bad=1')->assertUnprocessable();
        Auth::forgetGuards();
        $this->withToken($token)->getJson($path.'/999999/evidence')->assertNotFound();
        Auth::forgetGuards();
        $this->withToken($token)->getJson($path.'?owner=1')->assertUnprocessable();
        Auth::forgetGuards();
        $this->withToken($token)->postJson($path.'/'.$caseId.'/dismiss', [
            'reason' => 'short',
        ])->assertUnprocessable();
        Auth::forgetGuards();
        $this->withToken($token)->postJson($path.'/'.$caseId.'/dismiss', [
            'reason' => 'False positive review', 'block' => true,
        ])->assertUnprocessable();

        Auth::forgetGuards();
        $this->withToken($token)->postJson($path.'/'.$caseId.'/dismiss', [
            'reason' => 'False positive review',
        ])->assertOk()->assertJsonPath('status', 'dismissed');
        Auth::forgetGuards();
        $this->withToken($token)->postJson($path.'/'.$caseId.'/dismiss', [
            'reason' => 'False positive review',
        ])->assertOk();
        $this->assertDatabaseCount('market_review_decisions', 1);
        $this->assertDatabaseHas('market_review_decisions', [
            'case_id' => $caseId, 'actor_user_id' => $reviewer->id,
            'action' => 'dismissed', 'reason' => 'False positive review',
        ]);
        Auth::forgetGuards();
        $this->withToken($token)->postJson($path.'/'.$caseId.'/dismiss', [
            'reason' => 'Different decision reason',
        ])->assertStatus(409);
        Auth::forgetGuards();
        $this->withToken($token)->getJson($path)->assertOk()->assertJsonPath('cases', []);
        $this->assertDatabaseCount('market_trade_blocks', 0);

        $this->assertSame(0, Artisan::call('market:reviewer-role', [
            'email' => 'reviewer@example.com', 'action' => 'revoke', '--reason' => 'Local reviewer test revoke',
        ]));
        $this->assertDatabaseHas('role_assignment_events', [
            'user_id' => $reviewer->id, 'action' => 'revoked',
        ]);
        Auth::forgetGuards();
        $this->withToken($token)->getJson($path)->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($token)->getJson($path.'/'.$caseId.'/evidence')->assertForbidden();
    }
}
