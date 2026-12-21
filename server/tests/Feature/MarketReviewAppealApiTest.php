<?php

namespace Tests\Feature;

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
        $this->assertSame(['proposalId', 'status', 'message', 'decidedAt', 'appealStatus'], array_keys($notice));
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
}
