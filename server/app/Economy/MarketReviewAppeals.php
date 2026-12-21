<?php

namespace App\Economy;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class MarketReviewAppeals
{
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
            ->where('proposal.status', 'approved')
            ->where(function (Builder $pair) use ($user): void {
                $pair->where('review_case.lower_user_id', $user->id)
                    ->orWhere('review_case.higher_user_id', $user->id);
            })
            ->orderByDesc('proposal.id')->limit($limit)
            ->get(['proposal.id', 'proposal.decided_at', 'own_appeal.status as appeal_status'])
            ->map(fn (object $row): array => [
                'proposalId' => (int) $row->id,
                'status' => 'review-recommendation',
                'message' => 'A market trade review recommendation concerns your account. This review has not restricted trading.',
                'decidedAt' => $row->decided_at,
                'appealStatus' => $row->appeal_status,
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

    private function validateLimit(int $limit): void
    {
        if ($limit < 1 || $limit > 100) {
            throw new RuntimeException('Market review list limit must be 1 to 100.');
        }
    }
}
