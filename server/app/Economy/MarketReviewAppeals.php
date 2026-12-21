<?php

namespace App\Economy;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class MarketReviewAppeals
{
    public function __construct(private readonly MarketReviewerRoles $roles) {}

    /** @return list<array<string, mixed>> */
    public function notices(User $user, int $limit): array
    {
        $this->validateLimit($limit);

        return DB::table('market_block_proposals as proposal')
            ->join('market_review_cases as review_case', 'review_case.id', '=', 'proposal.case_id')
            ->leftJoin('market_review_appeals as own_appeal', function (JoinClause $join) use ($user): void {
                $join->on('own_appeal.proposal_id', '=', 'proposal.id')
                    ->where('own_appeal.appellant_user_id', '=', $user->id);
            })
            ->whereIn('proposal.status', ['approved', 'withdrawn'])
            ->where(function (Builder $pair) use ($user): void {
                $pair->where('review_case.lower_user_id', $user->id)
                    ->orWhere('review_case.higher_user_id', $user->id);
            })
            ->orderByDesc('proposal.id')->limit($limit)
            ->get(['proposal.id', 'proposal.status as proposal_status', 'proposal.decided_at',
                'own_appeal.status as appeal_status', 'own_appeal.decision_reason as appeal_decision_reason',
                'own_appeal.decided_at as appeal_decided_at'])
            ->map(fn (object $row): array => [
                'proposalId' => (int) $row->id,
                'status' => $row->proposal_status === 'withdrawn' ? 'review-withdrawn' : 'review-recommendation',
                'message' => $row->proposal_status === 'withdrawn'
                    ? 'The market trade review recommendation was withdrawn. This review did not restrict trading.'
                    : 'A market trade review recommendation concerns your account. This review has not restricted trading.',
                'decidedAt' => $row->decided_at,
                'appealStatus' => $row->appeal_status,
                'appealDecisionReason' => $row->appeal_decision_reason,
                'appealDecidedAt' => $row->appeal_decided_at,
            ])->all();
    }

    public function appeal(User $user, int $proposalId, string $reason): object
    {
        if ($proposalId < 1 || ! preg_match('/^[^\p{C}]{12,500}$/u', $reason)) {
            throw new RuntimeException('Invalid market review appeal.');
        }

        return DB::transaction(function () use ($user, $proposalId, $reason): object {
            if (DB::table('users')->where('id', $user->id)->lockForUpdate()->first() === null) {
                throw new RuntimeException('Market review notice not found.');
            }
            $proposal = DB::table('market_block_proposals as proposal')
                ->join('market_review_cases as review_case', 'review_case.id', '=', 'proposal.case_id')
                ->where('proposal.id', $proposalId)
                ->where(function (Builder $pair) use ($user): void {
                    $pair->where('review_case.lower_user_id', $user->id)
                        ->orWhere('review_case.higher_user_id', $user->id);
                })->select('proposal.id', 'proposal.status')->lockForUpdate()->first();
            if ($proposal === null) {
                throw new RuntimeException('Market review notice not found.');
            }
            $existing = DB::table('market_review_appeals')->where('proposal_id', $proposalId)
                ->where('appellant_user_id', $user->id)->first();
            if ($existing !== null) {
                if ($existing->reason === $reason) {
                    return $existing;
                }
                throw new RuntimeException('Market review appeal already submitted.');
            }
            if ($proposal->status !== 'approved') {
                throw new RuntimeException('Market review notice not found.');
            }
            $now = now('UTC');
            $id = DB::table('market_review_appeals')->insertGetId([
                'proposal_id' => $proposalId,
                'appellant_user_id' => $user->id,
                'reason' => $reason,
                'status' => 'pending',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return DB::table('market_review_appeals')->where('id', $id)->first();
        }, attempts: 3);
    }

    /** @return list<array<string, mixed>> */
    public function pending(int $limit): array
    {
        $this->validateLimit($limit);

        return DB::table('market_review_appeals as appeal')
            ->join('market_block_proposals as proposal', 'proposal.id', '=', 'appeal.proposal_id')
            ->where('appeal.status', 'pending')->orderBy('appeal.id')->limit($limit)
            ->get(['appeal.id', 'appeal.proposal_id', 'appeal.appellant_user_id',
                'appeal.reason', 'appeal.status', 'appeal.created_at',
                'proposal.case_id', 'proposal.evidence_hash'])
            ->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'proposalId' => (int) $row->proposal_id,
                'caseId' => (int) $row->case_id,
                'evidenceHash' => $row->evidence_hash,
                'appellantUserId' => (int) $row->appellant_user_id,
                'reason' => $row->reason,
                'status' => $row->status,
                'createdAt' => $row->created_at,
            ])->all();
    }

    public function decide(User $reviewer, int $appealId, string $decision, string $reason): object
    {
        if ($appealId < 1 || ! in_array($decision, ['accepted', 'denied'], true)
            || ! preg_match('/^[A-Za-z0-9 _.,-]{8,120}$/', $reason)) {
            throw new RuntimeException('Invalid market appeal decision.');
        }

        return DB::transaction(function () use ($reviewer, $appealId, $decision, $reason): object {
            if (DB::table('users')->where('id', $reviewer->id)->lockForUpdate()->first() === null
                || ! $this->roles->has($reviewer)
                || ! $this->roles->has($reviewer, MarketReviewerRoles::APPEAL_DECIDER)) {
                throw new RuntimeException('Market appeal decider roles required.');
            }
            $initial = DB::table('market_review_appeals')->where('id', $appealId)->first();
            if ($initial === null) {
                throw new RuntimeException('Market review appeal not found.');
            }
            $proposal = DB::table('market_block_proposals')->where('id', $initial->proposal_id)
                ->lockForUpdate()->first();
            $appeal = DB::table('market_review_appeals')->where('id', $appealId)
                ->lockForUpdate()->first();
            if ($proposal === null || $appeal === null) {
                throw new RuntimeException('Market review appeal not found.');
            }
            if (in_array((int) $reviewer->id, [(int) $appeal->appellant_user_id,
                (int) $proposal->proposer_user_id, (int) $proposal->checker_user_id], true)) {
                throw new RuntimeException('An independent reviewer must decide the appeal.');
            }
            if ($appeal->status !== 'pending') {
                if ($appeal->status === $decision && (int) $appeal->reviewer_user_id === (int) $reviewer->id
                    && $appeal->decision_reason === $reason) {
                    return $appeal;
                }
                throw new RuntimeException('Market review appeal already decided.');
            }
            if ($proposal->status !== 'approved') {
                throw new RuntimeException('Market review recommendation is no longer approved.');
            }
            $now = now('UTC');
            DB::table('market_review_appeals')->where('id', $appealId)->update([
                'status' => $decision,
                'reviewer_user_id' => $reviewer->id,
                'decision_reason' => $reason,
                'decided_at' => $now,
                'updated_at' => $now,
            ]);
            if ($decision === 'accepted') {
                DB::table('market_block_proposals')->where('id', $proposal->id)->update([
                    'status' => 'withdrawn', 'updated_at' => $now,
                ]);
                DB::table('market_review_appeals')->where('proposal_id', $proposal->id)
                    ->where('status', 'pending')->update([
                        'status' => 'closed',
                        'reviewer_user_id' => $reviewer->id,
                        'decision_reason' => 'Recommendation withdrawn after another appeal.',
                        'decided_at' => $now,
                        'updated_at' => $now,
                    ]);
            }

            return DB::table('market_review_appeals')->where('id', $appealId)->first();
        }, attempts: 3);
    }

    private function validateLimit(int $limit): void
    {
        if ($limit < 1 || $limit > 100) {
            throw new RuntimeException('Market review list limit must be 1 to 100.');
        }
    }
}
