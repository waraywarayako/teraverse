<?php

namespace App\Economy;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class MarketRoleChangeRequests
{
    public function __construct(private readonly MarketReviewerRoles $roles) {}

    public function propose(User $proposer, int $targetUserId, string $roleCode, string $action,
        string $reason, string $requestKey): object
    {
        if ($targetUserId < 1 || ! $this->assignableRole($roleCode)
            || ! in_array($action, ['grant', 'revoke'], true)
            || ! $this->validReason($reason) || ! preg_match('/^[A-Za-z0-9_-]{8,64}$/', $requestKey)) {
            throw new RuntimeException('Invalid market role change request.');
        }

        return DB::transaction(function () use ($proposer, $targetUserId, $roleCode, $action,
            $reason, $requestKey): object {
            $this->requireAdmin($proposer);
            $existing = DB::table('market_role_change_requests')
                ->where('proposer_user_id', $proposer->id)->where('request_key', $requestKey)->first();
            if ($existing !== null) {
                if ((int) $existing->target_user_id === $targetUserId && $existing->role_code === $roleCode
                    && $existing->action === $action && $existing->reason === $reason) {
                    return $existing;
                }
                throw new RuntimeException('Market role request key already used.');
            }
            $target = User::find($targetUserId);
            if ($target === null) {
                throw new RuntimeException('Market role target not found.');
            }
            if ($targetUserId === (int) $proposer->id || $this->roles->has($target, MarketReviewerRoles::ROLE_ADMIN)) {
                throw new RuntimeException('Market role target is not eligible.');
            }
            $now = now('UTC');
            $id = DB::table('market_role_change_requests')->insertGetId([
                'target_user_id' => $targetUserId,
                'proposer_user_id' => $proposer->id,
                'request_key' => $requestKey,
                'role_code' => $roleCode,
                'action' => $action,
                'reason' => $reason,
                'status' => 'pending',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return DB::table('market_role_change_requests')->where('id', $id)->first();
        }, attempts: 3);
    }

    public function decide(User $checker, int $requestId, string $decision, string $reason): object
    {
        if ($requestId < 1 || ! in_array($decision, ['approved', 'rejected'], true)
            || ! $this->validReason($reason)) {
            throw new RuntimeException('Invalid market role decision.');
        }

        return DB::transaction(function () use ($checker, $requestId, $decision, $reason): object {
            $this->requireAdmin($checker);
            $request = DB::table('market_role_change_requests')->where('id', $requestId)
                ->lockForUpdate()->first();
            if ($request === null) {
                throw new RuntimeException('Market role request not found.');
            }
            if (in_array((int) $checker->id, [(int) $request->proposer_user_id,
                (int) $request->target_user_id], true)) {
                throw new RuntimeException('An independent role administrator must decide.');
            }
            if ($request->status !== 'pending') {
                if ($request->status === $decision && (int) $request->checker_user_id === (int) $checker->id
                    && $request->decision_reason === $reason) {
                    return $request;
                }
                throw new RuntimeException('Market role request already decided.');
            }
            $target = User::whereKey($request->target_user_id)->lockForUpdate()->first();
            if ($target === null || $this->roles->has($target, MarketReviewerRoles::ROLE_ADMIN)) {
                throw new RuntimeException('Market role target is not eligible.');
            }
            $changed = false;
            if ($decision === 'approved') {
                $changed = $request->action === 'grant'
                    ? $this->roles->grant($target, $request->reason, $request->role_code, $checker, $requestId)
                    : $this->roles->revoke($target, $request->reason, $request->role_code, $checker, $requestId);
            }
            $now = now('UTC');
            DB::table('market_role_change_requests')->where('id', $requestId)->update([
                'status' => $decision,
                'checker_user_id' => $checker->id,
                'decision_reason' => $reason,
                'changed' => $changed,
                'decided_at' => $now,
                'updated_at' => $now,
            ]);

            return DB::table('market_role_change_requests')->where('id', $requestId)->first();
        }, attempts: 3);
    }

    /** @return list<array<string, mixed>> */
    public function list(int $limit, string $status): array
    {
        if ($limit < 1 || $limit > 100 || ! in_array($status, ['pending', 'approved', 'rejected'], true)) {
            throw new RuntimeException('Invalid market role request query.');
        }

        return DB::table('market_role_change_requests')->where('status', $status)
            ->orderByDesc('id')->limit($limit)->get()
            ->map(fn (object $row): array => $this->present($row))->all();
    }

    /** @return array<string, mixed> */
    public function present(object $request): array
    {
        return [
            'id' => (int) $request->id,
            'targetUserId' => (int) $request->target_user_id,
            'proposerUserId' => (int) $request->proposer_user_id,
            'checkerUserId' => $request->checker_user_id === null ? null : (int) $request->checker_user_id,
            'role' => $request->role_code,
            'action' => $request->action,
            'reason' => $request->reason,
            'status' => $request->status,
            'decisionReason' => $request->decision_reason,
            'changed' => $request->changed === null ? null : (bool) $request->changed,
            'createdAt' => $request->created_at,
            'decidedAt' => $request->decided_at,
        ];
    }

    private function requireAdmin(User $actor): void
    {
        if (DB::table('users')->where('id', $actor->id)->lockForUpdate()->first() === null
            || ! $this->roles->has($actor, MarketReviewerRoles::ROLE_ADMIN)) {
            throw new RuntimeException('Market role administrator required.');
        }
    }

    private function assignableRole(string $roleCode): bool
    {
        return in_array($roleCode, [MarketReviewerRoles::REVIEWER,
            MarketReviewerRoles::APPEAL_DECIDER, MarketReviewerRoles::PROPOSAL_APPROVER], true);
    }

    private function validReason(string $reason): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9 _.,-]{8,120}$/', $reason);
    }
}
