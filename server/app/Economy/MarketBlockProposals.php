<?php

namespace App\Economy;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class MarketBlockProposals
{
    public function __construct(private readonly MarketReviewerRoles $reviewers) {}

    public function propose(User $actor, int $caseId, string $evidenceHash, string $reason): object
    {
        $this->validate($caseId, $evidenceHash, $reason);

        return DB::transaction(function () use ($actor, $caseId, $evidenceHash, $reason): object {
            $this->requireReviewer($actor);
            $case = DB::table('market_review_cases')->where('id', $caseId)->lockForUpdate()->first();
            if ($case === null) {
                throw new RuntimeException('Market review case not found.');
            }
            $existing = DB::table('market_block_proposals')->where('case_id', $caseId)
                ->where('evidence_hash', $evidenceHash)->first();
            if ($existing !== null) {
                if ((int) $existing->proposer_user_id === (int) $actor->id
                    && $existing->proposal_reason === $reason) {
                    return $existing;
                }
                throw new RuntimeException('Market block proposal already exists.');
            }
            if ($case->status !== 'open' || $case->evidence_hash !== $evidenceHash) {
                throw new RuntimeException('Market review evidence is no longer open.');
            }
            if (! DB::table('market_review_events')->where('case_id', $caseId)
                ->where('evidence_hash', $evidenceHash)->exists()) {
                throw new RuntimeException('Market review evidence snapshot is unavailable.');
            }
            if (DB::table('market_trade_blocks')->where('lower_user_id', $case->lower_user_id)
                ->where('higher_user_id', $case->higher_user_id)->exists()) {
                throw new RuntimeException('Market trading pair is already blocked.');
            }
            $now = now('UTC');
            $id = DB::table('market_block_proposals')->insertGetId([
                'case_id' => $caseId,
                'evidence_hash' => $evidenceHash,
                'status' => 'pending',
                'proposer_user_id' => $actor->id,
                'proposal_reason' => $reason,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return DB::table('market_block_proposals')->where('id', $id)->first();
        }, attempts: 3);
    }

    public function decide(User $actor, int $proposalId, string $decision, string $reason): object
    {
        if ($proposalId < 1 || ! in_array($decision, ['approved', 'rejected'], true)) {
            throw new RuntimeException('Invalid market block decision.');
        }
        $this->validateReason($reason);

        return DB::transaction(function () use ($actor, $proposalId, $decision, $reason): object {
            $this->requireReviewer($actor);
            if (! $this->reviewers->has($actor, MarketReviewerRoles::PROPOSAL_APPROVER)) {
                throw new RuntimeException('Market proposal approver role required.');
            }
            $proposal = DB::table('market_block_proposals')->where('id', $proposalId)
                ->lockForUpdate()->first();
            if ($proposal === null) {
                throw new RuntimeException('Market block proposal not found.');
            }
            if ((int) $proposal->proposer_user_id === (int) $actor->id) {
                throw new RuntimeException('A second reviewer must decide the proposal.');
            }
            if ($proposal->status !== 'pending') {
                if ($proposal->status === $decision && (int) $proposal->checker_user_id === (int) $actor->id
                    && $proposal->decision_reason === $reason) {
                    return $proposal;
                }
                throw new RuntimeException('Market block proposal already decided.');
            }
            $case = DB::table('market_review_cases')->where('id', $proposal->case_id)
                ->lockForUpdate()->first();
            if ($case === null || $case->status !== 'open'
                || $case->evidence_hash !== $proposal->evidence_hash) {
                throw new RuntimeException('Market review evidence is no longer open.');
            }
            $now = now('UTC');
            DB::table('market_block_proposals')->where('id', $proposalId)->update([
                'status' => $decision,
                'checker_user_id' => $actor->id,
                'decision_reason' => $reason,
                'decided_at' => $now,
                'updated_at' => $now,
            ]);

            return DB::table('market_block_proposals')->where('id', $proposalId)->first();
        }, attempts: 3);
    }

    /** @return list<array<string, mixed>> */
    public function list(int $limit, string $status): array
    {
        if ($limit < 1 || $limit > 100 || ! in_array($status, ['pending', 'approved', 'rejected', 'withdrawn'], true)) {
            throw new RuntimeException('Invalid market block proposal query.');
        }

        return DB::table('market_block_proposals as proposal')
            ->join('market_review_cases as review_case', 'review_case.id', '=', 'proposal.case_id')
            ->where('proposal.status', $status)
            ->orderByDesc('proposal.id')->limit($limit)
            ->get(['proposal.*', 'review_case.evidence_hash as current_evidence_hash'])
            ->map(fn (object $row): array => $this->present($row))->all();
    }

    /** @return array<string, mixed> */
    public function present(object $proposal): array
    {
        return [
            'id' => (int) $proposal->id,
            'caseId' => (int) $proposal->case_id,
            'evidenceHash' => $proposal->evidence_hash,
            'status' => $proposal->status,
            'proposerUserId' => (int) $proposal->proposer_user_id,
            'proposalReason' => $proposal->proposal_reason,
            'checkerUserId' => $proposal->checker_user_id === null ? null : (int) $proposal->checker_user_id,
            'decisionReason' => $proposal->decision_reason,
            'createdAt' => $proposal->created_at,
            'decidedAt' => $proposal->decided_at,
            'currentEvidence' => isset($proposal->current_evidence_hash)
                ? $proposal->current_evidence_hash === $proposal->evidence_hash : null,
        ];
    }

    private function requireReviewer(User $actor): void
    {
        if (DB::table('users')->where('id', $actor->id)->lockForUpdate()->first() === null
            || ! $this->reviewers->has($actor)) {
            throw new RuntimeException('Market reviewer role required.');
        }
    }

    private function validate(int $caseId, string $evidenceHash, string $reason): void
    {
        if ($caseId < 1 || ! preg_match('/^[a-f0-9]{64}$/', $evidenceHash)) {
            throw new RuntimeException('Invalid market block proposal.');
        }
        $this->validateReason($reason);
    }

    private function validateReason(string $reason): void
    {
        if (! preg_match('/^[A-Za-z0-9 _.,-]{8,120}$/', $reason)) {
            throw new RuntimeException('Invalid market block reason.');
        }
    }
}
