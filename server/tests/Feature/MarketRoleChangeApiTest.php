<?php

namespace Tests\Feature;

use App\Economy\MarketReviewerRoles;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MarketRoleChangeApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_administrators_grant_and_revoke_a_role_with_actor_audit(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $first = User::factory()->create([
            'email' => 'first-admin@example.com', 'password' => Hash::make('a-long-test-password'),
        ]);
        $second = User::factory()->create();
        $target = User::factory()->create();
        $roles = app(MarketReviewerRoles::class);
        $path = '/api/admin/market/role-requests';
        $request = ['targetUserId' => $target->id, 'role' => MarketReviewerRoles::REVIEWER,
            'action' => 'grant', 'reason' => 'Approved reviewer access', 'requestKey' => 'review-grant-001'];
        $this->getJson($path)->assertUnauthorized();
        $this->postJson($path, $request)->assertUnauthorized();
        $unscoped = $first->createToken('unscoped', ['market:roles'])->plainTextToken;
        Auth::forgetGuards();
        $this->withToken($unscoped)->postJson($path, $request)->assertForbidden();

        $roles->grant($first, 'Local first admin grant', MarketReviewerRoles::ROLE_ADMIN);
        $roles->grant($second, 'Local second admin grant', MarketReviewerRoles::ROLE_ADMIN);
        Auth::forgetGuards();
        $firstToken = $this->postJson('/api/auth/login', [
            'email' => 'first-admin@example.com', 'password' => 'a-long-test-password',
        ])->assertOk()->json('token');
        $this->assertContains('market:roles', $first->tokens()->latest('id')->firstOrFail()->abilities);
        $this->assertNotContains('game:play', $first->tokens()->latest('id')->firstOrFail()->abilities);
        $secondToken = $second->createToken('admin', ['market:roles'])->plainTextToken;
        $firstGameToken = $first->createToken('game', ['game:read'])->plainTextToken;
        Auth::forgetGuards();
        $this->withToken($firstGameToken)->postJson($path, $request)->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($firstToken)->postJson($path, [
            ...$request, 'role' => MarketReviewerRoles::ROLE_ADMIN,
        ])->assertUnprocessable();
        Auth::forgetGuards();
        $this->withToken($firstToken)->postJson($path, [
            ...$request, 'targetUserId' => $first->id,
        ])->assertStatus(409);
        Auth::forgetGuards();
        $this->withToken($firstToken)->postJson($path, [
            ...$request, 'targetUserId' => $second->id,
        ])->assertStatus(409);
        Auth::forgetGuards();
        $created = $this->withToken($firstToken)->postJson($path, $request)
            ->assertOk()->assertJsonPath('status', 'pending')->json();
        $requestId = (int) $created['id'];
        $this->assertFalse($roles->has($target));
        Auth::forgetGuards();
        $this->withToken($firstToken)->postJson($path, $request)->assertOk()
            ->assertJsonPath('id', $requestId);
        Auth::forgetGuards();
        $this->withToken($firstToken)->postJson($path, [
            ...$request, 'reason' => 'Changed reviewer reason',
        ])->assertStatus(409);
        Auth::forgetGuards();
        $this->withToken($firstToken)->getJson($path)->assertOk()
            ->assertJsonPath('requests.0.id', $requestId);
        $decisionPath = $path.'/'.$requestId.'/decision';
        $approval = ['decision' => 'approved', 'reason' => 'Independent admin confirms'];
        Auth::forgetGuards();
        $this->withToken($firstToken)->postJson($decisionPath, $approval)->assertStatus(409);
        Auth::forgetGuards();
        $this->withToken($secondToken)->postJson($decisionPath, $approval)
            ->assertOk()->assertJsonPath('changed', true)->assertJsonPath('status', 'approved');
        $this->assertTrue($roles->has($target));
        $this->assertDatabaseHas('role_assignment_events', [
            'user_id' => $target->id, 'role_code' => MarketReviewerRoles::REVIEWER,
            'action' => 'granted', 'actor_user_id' => $second->id,
            'role_change_request_id' => $requestId,
        ]);
        Auth::forgetGuards();
        $this->withToken($secondToken)->postJson($decisionPath, $approval)->assertOk()
            ->assertJsonPath('changed', true);
        Auth::forgetGuards();
        $this->withToken($secondToken)->postJson($decisionPath, [
            'decision' => 'rejected', 'reason' => 'Changed decision reason',
        ])->assertStatus(409);

        $revoke = [...$request, 'action' => 'revoke', 'reason' => 'End reviewer access',
            'requestKey' => 'review-revoke-001'];
        Auth::forgetGuards();
        $revokeId = $this->withToken($firstToken)->postJson($path, $revoke)->assertOk()->json('id');
        Auth::forgetGuards();
        $this->withToken($secondToken)->postJson($path.'/'.$revokeId.'/decision', $approval)
            ->assertOk()->assertJsonPath('changed', true);
        $this->assertFalse($roles->has($target));
        $this->assertDatabaseHas('role_assignment_events', [
            'user_id' => $target->id, 'role_code' => MarketReviewerRoles::REVIEWER,
            'action' => 'revoked', 'actor_user_id' => $second->id,
            'role_change_request_id' => $revokeId,
        ]);
        $this->assertDatabaseCount('market_trade_blocks', 0);
        $this->assertSame(0, DB::table('tg_postings')->count());
        $roles->revoke($second, 'Local second admin revoke', MarketReviewerRoles::ROLE_ADMIN);
        Auth::forgetGuards();
        $this->withToken($secondToken)->getJson($path)->assertForbidden();
    }

    public function test_rejected_request_never_changes_a_role_and_noop_approval_is_recorded(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $target = User::factory()->create();
        $roles = app(MarketReviewerRoles::class);
        $roles->grant($first, 'Local first admin grant', MarketReviewerRoles::ROLE_ADMIN);
        $roles->grant($second, 'Local second admin grant', MarketReviewerRoles::ROLE_ADMIN);
        $firstToken = $first->createToken('admin', ['market:roles'])->plainTextToken;
        $secondToken = $second->createToken('admin', ['market:roles'])->plainTextToken;
        $path = '/api/admin/market/role-requests';
        $request = ['targetUserId' => $target->id, 'role' => MarketReviewerRoles::APPEAL_DECIDER,
            'action' => 'grant', 'reason' => 'Appeal review assignment', 'requestKey' => 'appeal-role-001'];
        $rejectedId = $this->withToken($firstToken)->postJson($path, $request)->assertOk()->json('id');
        $roles->grant($target, 'Temporary local admin grant', MarketReviewerRoles::ROLE_ADMIN);
        Auth::forgetGuards();
        $this->withToken($secondToken)->postJson($path.'/'.$rejectedId.'/decision', [
            'decision' => 'approved', 'reason' => 'Independent admin confirms',
        ])->assertStatus(409);
        $roles->revoke($target, 'Temporary local admin revoke', MarketReviewerRoles::ROLE_ADMIN);
        Auth::forgetGuards();
        $this->withToken($secondToken)->postJson($path.'/'.$rejectedId.'/decision', [
            'decision' => 'rejected', 'reason' => 'Insufficient reviewer training',
        ])->assertOk()->assertJsonPath('changed', false);
        $this->assertFalse($roles->has($target, MarketReviewerRoles::APPEAL_DECIDER));
        $roles->grant($target, 'Existing local appeal grant', MarketReviewerRoles::APPEAL_DECIDER);
        Auth::forgetGuards();
        $noopId = $this->withToken($firstToken)->postJson($path, [
            ...$request, 'requestKey' => 'appeal-role-002',
        ])->assertOk()->json('id');
        Auth::forgetGuards();
        $this->withToken($secondToken)->postJson($path.'/'.$noopId.'/decision', [
            'decision' => 'approved', 'reason' => 'Independent admin confirms',
        ])->assertOk()->assertJsonPath('changed', false);
        $this->assertSame(1, DB::table('role_assignment_events')->where('user_id', $target->id)
            ->where('role_code', MarketReviewerRoles::APPEAL_DECIDER)->count());
        $this->assertDatabaseCount('market_trade_blocks', 0);
    }
}
