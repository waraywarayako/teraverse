<?php

namespace Tests\Feature;

use App\Economy\MarketBlockProposals;
use App\Economy\MarketReviewerRoles;
use App\Economy\MarketReviewService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class MarketBlockProposalApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_distinct_reviewers_can_record_approval_without_enforcing_a_block(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        [$caseId, $hash] = $this->caseWithEvidence();
        $maker = User::factory()->create();
        $checker = User::factory()->create();
        $roles = app(MarketReviewerRoles::class);
        $roles->grant($maker, 'Local maker test grant');
        $roles->grant($maker, 'Local maker approver grant', MarketReviewerRoles::PROPOSAL_APPROVER);
        $roles->grant($checker, 'Local checker test grant');
        $makerToken = $maker->createToken('maker', ['market:review', 'market:proposal-decide'])->plainTextToken;
        $checkerToken = $checker->createToken('checker', ['market:review', 'market:proposal-decide'])->plainTextToken;
        $checkerReviewToken = $checker->createToken('checker-review', ['market:review'])->plainTextToken;
        $gameToken = $checker->createToken('game', ['game:read'])->plainTextToken;
        $path = '/api/admin/market/review-cases/'.$caseId.'/block-proposals';
        $this->postJson($path, ['evidenceHash' => $hash, 'reason' => 'Repeated pair requires review'])
            ->assertUnauthorized();
        $this->getJson('/api/admin/market/block-proposals')->assertUnauthorized();
        Auth::forgetGuards();
        $this->withToken($gameToken)->postJson($path, [
            'evidenceHash' => $hash, 'reason' => 'Repeated pair requires review',
        ])->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($makerToken)->postJson($path, [
            'evidenceHash' => $hash, 'reason' => 'short',
        ])->assertUnprocessable();
        Auth::forgetGuards();
        $proposal = $this->withToken($makerToken)->postJson($path, [
            'evidenceHash' => $hash, 'reason' => 'Repeated pair requires review',
        ])->assertOk()->assertJsonPath('status', 'pending');
        $proposalId = $proposal->json('id');
        $this->assertDatabaseCount('market_block_proposals', 1);
        $this->assertDatabaseCount('market_trade_blocks', 0);

        Auth::forgetGuards();
        $this->withToken($makerToken)->postJson($path, [
            'evidenceHash' => $hash, 'reason' => 'Repeated pair requires review',
        ])->assertOk()->assertJsonPath('id', $proposalId);
        Auth::forgetGuards();
        $this->withToken($checkerToken)->postJson($path, [
            'evidenceHash' => $hash, 'reason' => 'Different proposal reason',
        ])->assertStatus(409);
        Auth::forgetGuards();
        $this->withToken($makerToken)->postJson('/api/admin/market/review-cases/'.$caseId.'/dismiss', [
            'reason' => 'Cannot dismiss pending proposal',
        ])->assertStatus(409);
        $decisionPath = '/api/admin/market/block-proposals/'.$proposalId.'/decision';
        Auth::forgetGuards();
        $this->withToken($makerToken)->postJson($decisionPath, [
            'decision' => 'approved', 'reason' => 'Separate reviewer confirms',
        ])->assertStatus(409);
        Auth::forgetGuards();
        $this->withToken($gameToken)->postJson($decisionPath, [
            'decision' => 'approved', 'reason' => 'Separate reviewer confirms',
        ])->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($checkerToken)->postJson($decisionPath, [
            'decision' => 'approved', 'reason' => 'Separate reviewer confirms',
        ])->assertForbidden();
        $roles->grant($checker, 'Local checker approver grant', MarketReviewerRoles::PROPOSAL_APPROVER);
        Auth::forgetGuards();
        $this->withToken($checkerReviewToken)->postJson($decisionPath, [
            'decision' => 'approved', 'reason' => 'Separate reviewer confirms',
        ])->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($checkerToken)->postJson($decisionPath, [
            'decision' => 'approved', 'reason' => 'Separate reviewer confirms',
        ])->assertOk()->assertJsonPath('status', 'approved')
            ->assertJsonPath('checkerUserId', $checker->id);
        Auth::forgetGuards();
        $this->withToken($checkerToken)->postJson($decisionPath, [
            'decision' => 'approved', 'reason' => 'Separate reviewer confirms',
        ])->assertOk();
        Auth::forgetGuards();
        $this->withToken($checkerToken)->postJson($decisionPath, [
            'decision' => 'rejected', 'reason' => 'Changed checker verdict',
        ])->assertStatus(409);
        Auth::forgetGuards();
        $this->withToken($checkerToken)->getJson('/api/admin/market/block-proposals?status=approved')
            ->assertOk()->assertJsonCount(1, 'proposals')
            ->assertJsonPath('proposals.0.currentEvidence', true)
            ->assertJsonPath('proposals.0.proposerUserId', $maker->id);
        $this->assertDatabaseHas('market_block_proposals', [
            'id' => $proposalId, 'status' => 'approved', 'proposer_user_id' => $maker->id,
            'checker_user_id' => $checker->id,
        ]);
        $this->assertDatabaseCount('market_block_proposals', 1);
        $this->assertDatabaseCount('market_trade_blocks', 0);
        $this->assertDatabaseCount('market_review_decisions', 0);

        $roles->revoke($checker, 'Local checker approver revoke', MarketReviewerRoles::PROPOSAL_APPROVER);
        Auth::forgetGuards();
        $this->withToken($checkerToken)->postJson($decisionPath, [
            'decision' => 'approved', 'reason' => 'Separate reviewer confirms',
        ])->assertForbidden();
        $roles->revoke($checker, 'Local checker test revoke');
        Auth::forgetGuards();
        $this->withToken($checkerToken)->getJson('/api/admin/market/block-proposals')->assertForbidden();
    }

    public function test_stale_evidence_cannot_be_approved_and_rejection_allows_dismissal(): void
    {
        [$caseId, $hash] = $this->caseWithEvidence();
        $maker = User::factory()->create();
        $checker = User::factory()->create();
        $roles = app(MarketReviewerRoles::class);
        $roles->grant($maker, 'Local maker test grant');
        $roles->grant($checker, 'Local checker test grant');
        $roles->grant($checker, 'Local checker approver grant', MarketReviewerRoles::PROPOSAL_APPROVER);
        $proposals = app(MarketBlockProposals::class);
        $proposal = $proposals->propose($maker, $caseId, $hash, 'Repeated pair requires review');
        DB::table('market_review_cases')->where('id', $caseId)->update([
            'evidence_hash' => str_repeat('b', 64),
        ]);
        $replayed = $proposals->propose($maker, $caseId, $hash, 'Repeated pair requires review');
        $this->assertSame((int) $proposal->id, (int) $replayed->id);
        try {
            $proposals->propose($checker, $caseId, $hash, 'New proposal for stale evidence');
            $this->fail('A new proposal on stale evidence should be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Market block proposal already exists.', $exception->getMessage());
        }
        try {
            $proposals->decide($checker, (int) $proposal->id, 'approved', 'Separate reviewer confirms');
            $this->fail('Stale evidence should not be approved.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Market review evidence is no longer open.', $exception->getMessage());
        }
        $this->assertDatabaseHas('market_block_proposals', ['id' => $proposal->id, 'status' => 'pending']);
        DB::table('market_review_cases')->where('id', $caseId)->update(['evidence_hash' => $hash]);
        $rejected = $proposals->decide($checker, (int) $proposal->id, 'rejected', 'Evidence is inconclusive');
        $this->assertSame('rejected', $rejected->status);
        app(MarketReviewService::class)->dismiss($maker, $caseId, 'False positive review');
        $this->assertDatabaseHas('market_review_cases', ['id' => $caseId, 'status' => 'dismissed']);
        $this->assertDatabaseCount('market_trade_blocks', 0);
    }

    /** @return array{int, string} */
    private function caseWithEvidence(): array
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $hash = str_repeat('a', 64);
        $now = now('UTC');
        $caseId = DB::table('market_review_cases')->insertGetId([
            'lower_user_id' => min($first->id, $second->id),
            'higher_user_id' => max($first->id, $second->id),
            'status' => 'open', 'last_fill_id' => 1, 'fill_count' => 3, 'volume' => 3,
            'evidence_hash' => $hash,
            'reasons' => json_encode(['repeated-pair'], JSON_THROW_ON_ERROR),
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('market_review_events')->insert([
            'case_id' => $caseId, 'kind' => 'opened', 'evidence_hash' => $hash,
            'period_days' => 7, 'as_of_date' => $now->toDateString(),
            'last_fill_id' => 1, 'fill_count' => 3, 'volume' => 3,
            'reasons' => json_encode(['repeated-pair'], JSON_THROW_ON_ERROR),
            'created_at' => $now, 'updated_at' => $now,
        ]);

        return [$caseId, $hash];
    }
}
