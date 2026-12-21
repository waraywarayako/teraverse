<?php

namespace Tests\Feature;

use App\Economy\MarketBlockProposals;
use App\Economy\MarketReviewAppeals;
use App\Economy\MarketReviewerRoles;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MarketReviewAppealApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_affected_players_receive_notices_and_can_submit_one_appeal_each(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $first = User::factory()->create();
        $second = User::factory()->create();
        $outsider = User::factory()->create();
        $reviewer = User::factory()->create();
        $maker = User::factory()->create();
        $checker = User::factory()->create();
        [$caseId, $proposalId] = $this->approvedProposal($first, $second, $maker, $checker);
        $now = now('UTC');
        $pendingProposalId = DB::table('market_block_proposals')->insertGetId([
            'case_id' => $caseId, 'evidence_hash' => str_repeat('b', 64),
            'status' => 'pending', 'proposer_user_id' => $maker->id,
            'proposal_reason' => 'Unfinished review reason',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $firstRead = $first->createToken('read', ['game:read'])->plainTextToken;
        $firstPlay = $first->createToken('play', ['game:play'])->plainTextToken;
        $secondToken = $second->createToken('game', ['game:read', 'game:play'])->plainTextToken;
        $outsiderToken = $outsider->createToken('game', ['game:read', 'game:play'])->plainTextToken;
        $reviewerToken = $reviewer->createToken('review', ['market:review'])->plainTextToken;
        $noticePath = '/api/market/review-notices';
        $appealPath = $noticePath.'/'.$proposalId.'/appeal';
        $queuePath = '/api/admin/market/review-appeals';

        $this->getJson($noticePath)->assertUnauthorized();
        $this->postJson($appealPath, ['reason' => 'These were ordinary wheat sales.'])->assertUnauthorized();
        $this->getJson($queuePath)->assertUnauthorized();
        Auth::forgetGuards();
        $notice = $this->withToken($firstRead)->getJson($noticePath)->assertOk()
            ->assertJsonCount(1, 'notices')->assertJsonPath('notices.0.proposalId', $proposalId)
            ->assertJsonPath('notices.0.appealStatus', null)->json('notices.0');
        $this->assertSame(['proposalId', 'status', 'message', 'decidedAt', 'appealStatus',
            'appealDecisionReason', 'appealDecidedAt'], array_keys($notice));
        $this->assertStringContainsString('not restricted', $notice['message']);
        $this->assertStringNotContainsString('Sensitive reviewer reasoning', json_encode($notice, JSON_THROW_ON_ERROR));
        Auth::forgetGuards();
        $this->withToken($outsiderToken)->getJson($noticePath)->assertOk()->assertJsonPath('notices', []);
        Auth::forgetGuards();
        $this->withToken($outsiderToken)->postJson($appealPath, [
            'reason' => 'I was not part of these trades.',
        ])->assertNotFound();
        Auth::forgetGuards();
        $this->withToken($firstPlay)->postJson($noticePath.'/'.$pendingProposalId.'/appeal', [
            'reason' => 'This proposal has not been approved.',
        ])->assertNotFound();
        Auth::forgetGuards();
        $this->withToken($firstRead)->postJson($appealPath, [
            'reason' => 'These were ordinary wheat sales.',
        ])->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($firstPlay)->getJson($noticePath)->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($firstPlay)->postJson($appealPath, [
            'reason' => 'short',
        ])->assertUnprocessable();
        Auth::forgetGuards();
        $this->withToken($firstPlay)->postJson($appealPath, [
            'reason' => 'These were ordinary wheat sales.', 'otherUserId' => $second->id,
        ])->assertUnprocessable();

        Auth::forgetGuards();
        $firstAppeal = $this->withToken($firstPlay)->postJson($appealPath, [
            'reason' => 'These were ordinary wheat sales.',
        ])->assertOk()->assertJsonPath('status', 'pending')->json('id');
        Auth::forgetGuards();
        $this->withToken($firstPlay)->postJson($appealPath, [
            'reason' => 'These were ordinary wheat sales.',
        ])->assertOk()->assertJsonPath('id', $firstAppeal);
        Auth::forgetGuards();
        $this->withToken($firstPlay)->postJson($appealPath, [
            'reason' => 'A different appeal explanation.',
        ])->assertStatus(409);
        Auth::forgetGuards();
        $this->withToken($secondToken)->postJson($appealPath, [
            'reason' => 'Magkahiwalay na normal na bentahan ito.',
        ])->assertOk()->assertJsonPath('status', 'pending');
        $this->assertDatabaseCount('market_review_appeals', 2);
        $this->assertDatabaseCount('market_trade_blocks', 0);
        Auth::forgetGuards();
        $this->withToken($firstRead)->getJson($noticePath)->assertOk()
            ->assertJsonPath('notices.0.appealStatus', 'pending');

        Auth::forgetGuards();
        $this->withToken($reviewerToken)->getJson($queuePath)->assertForbidden();
        app(MarketReviewerRoles::class)->grant($reviewer, 'Local appeal reviewer grant');
        Auth::forgetGuards();
        $this->withToken($reviewerToken)->getJson($queuePath)->assertOk()
            ->assertJsonCount(2, 'appeals')->assertJsonPath('appeals.0.appellantUserId', $first->id)
            ->assertJsonPath('appeals.0.reason', 'These were ordinary wheat sales.');
        app(MarketReviewerRoles::class)->revoke($reviewer, 'Local appeal reviewer revoke');
        Auth::forgetGuards();
        $this->withToken($reviewerToken)->getJson($queuePath)->assertForbidden();
    }

    public function test_independent_reviewer_accepts_one_appeal_and_closes_others_without_a_block(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $first = User::factory()->create();
        $second = User::factory()->create();
        $maker = User::factory()->create();
        $checker = User::factory()->create();
        $independent = User::factory()->create();
        [, $proposalId] = $this->approvedProposal($first, $second, $maker, $checker);
        $appeals = app(MarketReviewAppeals::class);
        $firstAppeal = $appeals->appeal($first, $proposalId, 'These were ordinary wheat sales.');
        $secondAppeal = $appeals->appeal($second, $proposalId, 'I can explain these transactions.');
        $roles = app(MarketReviewerRoles::class);
        foreach ([$first, $maker, $checker, $independent] as $reviewer) {
            $roles->grant($reviewer, 'Local appeal review grant');
            $roles->grant($reviewer, 'Local appeal decision grant', MarketReviewerRoles::APPEAL_DECIDER);
        }
        $firstToken = $first->createToken('review', ['market:review', 'market:appeal-decide'])->plainTextToken;
        $makerToken = $maker->createToken('review', ['market:review', 'market:appeal-decide'])->plainTextToken;
        $checkerToken = $checker->createToken('review', ['market:review', 'market:appeal-decide'])->plainTextToken;
        $independentToken = $independent->createToken('review', ['market:review', 'market:appeal-decide'])->plainTextToken;
        $path = '/api/admin/market/review-appeals/'.$firstAppeal->id.'/decision';
        $decision = ['decision' => 'accepted', 'reason' => 'Appeal evidence supports withdrawal'];
        $this->postJson($path, $decision)->assertUnauthorized();
        foreach ([$firstToken, $makerToken, $checkerToken] as $token) {
            Auth::forgetGuards();
            $this->withToken($token)->postJson($path, $decision)->assertStatus(409);
        }
        Auth::forgetGuards();
        $this->withToken($independentToken)->postJson($path, [
            'decision' => 'accepted', 'reason' => 'short',
        ])->assertUnprocessable();
        Auth::forgetGuards();
        $this->withToken($independentToken)->postJson($path, $decision)
            ->assertOk()->assertJsonPath('status', 'accepted');
        Auth::forgetGuards();
        $this->withToken($independentToken)->postJson($path, $decision)
            ->assertOk()->assertJsonPath('id', (int) $firstAppeal->id);
        Auth::forgetGuards();
        $this->withToken($independentToken)->postJson($path, [
            'decision' => 'denied', 'reason' => 'Changed decision reason',
        ])->assertStatus(409);
        $this->assertDatabaseHas('market_block_proposals', [
            'id' => $proposalId, 'status' => 'withdrawn',
        ]);
        $this->assertDatabaseHas('market_review_appeals', [
            'id' => $firstAppeal->id, 'status' => 'accepted',
            'reviewer_user_id' => $independent->id,
        ]);
        $this->assertDatabaseHas('market_review_appeals', [
            'id' => $secondAppeal->id, 'status' => 'closed',
            'reviewer_user_id' => $independent->id,
        ]);
        $this->assertDatabaseCount('market_trade_blocks', 0);
        $this->assertCount(1, app(MarketBlockProposals::class)->list(20, 'withdrawn'));
        Auth::forgetGuards();
        $this->withToken($independentToken)->getJson('/api/admin/market/review-appeals')
            ->assertOk()->assertJsonPath('appeals', []);

        $firstGameToken = $first->createToken('game', ['game:read'])->plainTextToken;
        $secondGameToken = $second->createToken('game', ['game:read'])->plainTextToken;
        Auth::forgetGuards();
        $this->withToken($firstGameToken)->getJson('/api/market/review-notices')->assertOk()
            ->assertJsonPath('notices.0.status', 'review-withdrawn')
            ->assertJsonPath('notices.0.appealStatus', 'accepted')
            ->assertJsonPath('notices.0.appealDecisionReason', 'Appeal evidence supports withdrawal');
        Auth::forgetGuards();
        $this->withToken($secondGameToken)->getJson('/api/market/review-notices')->assertOk()
            ->assertJsonPath('notices.0.status', 'review-withdrawn')
            ->assertJsonPath('notices.0.appealStatus', 'closed')
            ->assertJsonPath('notices.0.appealDecisionReason', 'Recommendation withdrawn after another appeal.');
        $roles->revoke($independent, 'Local appeal review revoke');
        Auth::forgetGuards();
        $this->withToken($independentToken)->postJson($path, $decision)->assertForbidden();
    }

    public function test_denied_appeal_remains_visible_without_changing_trades(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $maker = User::factory()->create();
        $checker = User::factory()->create();
        $independent = User::factory()->create();
        [, $proposalId] = $this->approvedProposal($first, $second, $maker, $checker);
        $appeal = app(MarketReviewAppeals::class)->appeal($first, $proposalId, 'These were ordinary wheat sales.');
        app(MarketReviewerRoles::class)->grant($independent, 'Local appeal review grant');
        app(MarketReviewerRoles::class)->grant($independent, 'Local appeal decision grant',
            MarketReviewerRoles::APPEAL_DECIDER);
        $token = $independent->createToken('review', ['market:review', 'market:appeal-decide'])->plainTextToken;
        $this->withToken($token)->postJson('/api/admin/market/review-appeals/'.$appeal->id.'/decision', [
            'decision' => 'denied', 'reason' => 'Recorded evidence remains consistent',
        ])->assertOk()->assertJsonPath('status', 'denied');
        $this->assertDatabaseHas('market_block_proposals', ['id' => $proposalId, 'status' => 'approved']);
        $this->assertDatabaseCount('market_trade_blocks', 0);
        $gameToken = $first->createToken('game', ['game:read'])->plainTextToken;
        Auth::forgetGuards();
        $this->withToken($gameToken)->getJson('/api/market/review-notices')->assertOk()
            ->assertJsonPath('notices.0.status', 'review-recommendation')
            ->assertJsonPath('notices.0.appealStatus', 'denied')
            ->assertJsonPath('notices.0.appealDecisionReason', 'Recorded evidence remains consistent');
    }

    public function test_appeal_decision_requires_both_current_roles_and_the_dedicated_token_ability(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $maker = User::factory()->create();
        $checker = User::factory()->create();
        $decider = User::factory()->create();
        [, $proposalId] = $this->approvedProposal($first, $second, $maker, $checker);
        $appeal = app(MarketReviewAppeals::class)->appeal($first, $proposalId, 'These were ordinary wheat sales.');
        $roles = app(MarketReviewerRoles::class);
        $roles->grant($decider, 'Local reviewer grant');
        $reviewToken = $decider->createToken('review', ['market:review'])->plainTextToken;
        $decisionToken = $decider->createToken('decision', ['market:review', 'market:appeal-decide'])->plainTextToken;
        $path = '/api/admin/market/review-appeals/'.$appeal->id.'/decision';
        $payload = ['decision' => 'denied', 'reason' => 'Recorded evidence remains consistent'];
        $this->withToken($decisionToken)->postJson($path, $payload)->assertForbidden();
        $roles->grant($decider, 'Local decision grant', MarketReviewerRoles::APPEAL_DECIDER);
        Auth::forgetGuards();
        $this->withToken($reviewToken)->postJson($path, $payload)->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($decisionToken)->postJson($path, $payload)->assertOk()
            ->assertJsonPath('status', 'denied');
        $roles->revoke($decider, 'Local decision revoke', MarketReviewerRoles::APPEAL_DECIDER);
        Auth::forgetGuards();
        $this->withToken($decisionToken)->postJson($path, $payload)->assertForbidden();
        $this->assertDatabaseHas('role_assignment_events', [
            'user_id' => $decider->id, 'role_code' => MarketReviewerRoles::APPEAL_DECIDER,
            'action' => 'revoked',
        ]);
        $this->assertDatabaseCount('market_trade_blocks', 0);
    }

    /** @return array{int, int} */
    private function approvedProposal(User $first, User $second, User $maker, User $checker): array
    {
        $now = now('UTC');
        $caseId = DB::table('market_review_cases')->insertGetId([
            'lower_user_id' => min($first->id, $second->id),
            'higher_user_id' => max($first->id, $second->id),
            'status' => 'open', 'last_fill_id' => 3, 'fill_count' => 3, 'volume' => 3,
            'evidence_hash' => str_repeat('a', 64),
            'reasons' => json_encode(['repeated-pair'], JSON_THROW_ON_ERROR),
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $proposalId = DB::table('market_block_proposals')->insertGetId([
            'case_id' => $caseId, 'evidence_hash' => str_repeat('a', 64),
            'status' => 'approved', 'proposer_user_id' => $maker->id,
            'proposal_reason' => 'Sensitive reviewer reasoning',
            'checker_user_id' => $checker->id,
            'decision_reason' => 'Confirmed by checker',
            'decided_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);

        return [$caseId, $proposalId];
    }
}
